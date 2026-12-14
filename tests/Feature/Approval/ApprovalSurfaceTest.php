<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Support\Facades\Event;
use Modules\Approval\Actions\BulkApprove;
use Modules\Approval\Actions\DelegateApprovals;
use Modules\Approval\Actions\RevokeDelegation;
use Modules\Approval\Actions\SubmitApprovalRequest;
use Modules\Approval\Approval\PeriodUnlockHandler;
use Modules\Approval\Console\Commands\DailyDigestCommand;
use Modules\Approval\Contracts\ApproverResolver;
use Modules\Approval\Contributions\PendingApprovalsAttentionProvider;
use Modules\Approval\Enums\ApprovalRequestStatus;
use Modules\Approval\Events\ApprovalDigestQueued;
use Modules\Approval\Models\ApprovalDelegation;
use Modules\Approval\Models\ApprovalWorkflow;
use Modules\Approval\Services\ApproverResolverRegistry;
use Modules\Approval\Services\ConditionEvaluator;
use Modules\Approval\Services\DelegationLookup;
use Modules\Core\Enums\PeriodLockModule;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Services\PeriodLockService;
use Modules\Core\Tenancy\Tenancy;
use Tests\Support\ActsAsRole;
use Tests\Support\RegistersTestApprovalType;
use Tests\Support\TwoTenantFixture;

beforeEach(function (): void {
    RegistersTestApprovalType::register();
});

it('posts decide withdraw resubmit and bulk approve through app routes', function (): void {
    $fixture = TwoTenantFixture::create();
    $admin = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);
    $principal = ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);
    $host = 'http://'.$fixture->tenantA['domain']->domain;

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $request = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'HTTP decide path'],
        title: 'HTTP',
        branchId: $fixture->tenantA['branch1']->id,
    );

    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    $this->post($host.'/app/approval/requests/'.$request->uuid.'/decide', [
        'decision' => 'returned',
        'comment' => 'Please clarify the note',
    ])->assertRedirect();

    expect($request->fresh()->status)->toBe(ApprovalRequestStatus::Returned);

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $this->post($host.'/app/approval/requests/'.$request->uuid.'/resubmit')->assertRedirect();
    expect($request->fresh()->status)->toBe(ApprovalRequestStatus::Pending);

    $second = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Bulk candidate'],
        title: 'Bulk',
        branchId: $fixture->tenantA['branch1']->id,
    );

    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    $this->post($host.'/app/approval/requests/bulk-approve', [
        'request_ids' => [$second->uuid, 'missing-ulid'],
        'comment' => 'Batch ok',
    ])->assertRedirect();

    expect($second->fresh()->status)->toBe(ApprovalRequestStatus::Approved);

    $toWithdraw = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Will withdraw'],
        title: 'Withdraw me',
        branchId: $fixture->tenantA['branch1']->id,
    );

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $this->post($host.'/app/approval/requests/'.$toWithdraw->uuid.'/withdraw')->assertRedirect();
    expect($toWithdraw->fresh()->status)->toBe(ApprovalRequestStatus::Withdrawn);
});

it('saves workflow versions and creates branch overrides via the editor', function (): void {
    $fixture = TwoTenantFixture::create();
    $admin = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);
    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);
    $host = 'http://'.$fixture->tenantA['domain']->domain;

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Seed workflow'],
        title: 'Seed',
        branchId: $fixture->tenantA['branch1']->id,
    );

    $workflow = ApprovalWorkflow::query()
        ->where('request_type', 'test_approval')
        ->where('is_active', true)
        ->whereNull('branch_id')
        ->firstOrFail();

    $this->put($host.'/app/approval/workflows/'.$workflow->uuid, [
        'name' => 'Branch override',
        'branch_id' => $fixture->tenantA['branch1']->id,
        'steps' => [
            [
                'name' => 'Principal',
                'resolver_type' => 'principal_of_branch',
                'mode' => 'any',
            ],
            [
                'name' => 'Owner',
                'resolver_type' => 'owner',
                'mode' => 'all',
                'condition' => ['field' => 'amount', 'op' => '>', 'value' => 1000],
            ],
        ],
    ])->assertRedirect();

    expect(
        ApprovalWorkflow::query()
            ->where('request_type', 'test_approval')
            ->where('branch_id', $fixture->tenantA['branch1']->id)
            ->where('is_active', true)
            ->exists()
    )->toBeTrue();

    $this->post($host.'/app/approval/workflows', [
        'request_type' => 'period_unlock',
        'branch_id' => $fixture->tenantA['branch1']->id,
    ])->assertRedirect();
});

it('creates and revokes delegations through the UI and actions', function (): void {
    $fixture = TwoTenantFixture::create();
    $admin = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);
    $principal = ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);
    $vice = ActsAsRole::perform('vice_principal', $fixture->orgA, $fixture->tenantA['branch1']);
    $host = 'http://'.$fixture->tenantA['domain']->domain;

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);

    $this->post($host.'/app/approval/delegations', [
        'delegator_user_id' => $principal->id,
        'delegate_user_id' => $vice->id,
        'starts_on' => now()->toDateString(),
        'ends_on' => now()->addDays(7)->toDateString(),
        'reason' => 'Cover while away',
        'request_types' => ['test_approval'],
    ])->assertRedirect();

    $delegation = ApprovalDelegation::query()->where('delegate_user_id', $vice->id)->firstOrFail();

    $this->delete($host.'/app/approval/delegations/'.$delegation->uuid)->assertRedirect();
    expect($delegation->fresh()->revoked_at)->not->toBeNull();

    $fresh = app(DelegateApprovals::class)->execute(
        delegator: $principal,
        delegate: $vice,
        startsOn: now()->toImmutable(),
        endsOn: now()->addDays(3)->toImmutable(),
        reason: 'Second window',
    );
    app(RevokeDelegation::class)->execute($fresh, $admin);
    expect($fresh->fresh()->revoked_at)->not->toBeNull();
});

it('fans out the daily digest and surfaces pending attention items', function (): void {
    Event::fake([ApprovalDigestQueued::class]);

    $fixture = TwoTenantFixture::create();
    $admin = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);
    $principal = ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Digest pending'],
        title: 'Digest',
        branchId: $fixture->tenantA['branch1']->id,
    );

    Carbon::setTestNow(now()->addHours(30));
    try {
        Tenancy::actAs($fixture->orgA, $fixture->tenantA['branch1']);
        Tenancy::current()->userId = (int) $principal->id;
        $items = app(PendingApprovalsAttentionProvider::class)->items();
        expect($items)->not->toBeEmpty()
            ->and($items[0]->severity)->toBe('high');
    } finally {
        Carbon::setTestNow();
    }

    $this->artisan(DailyDigestCommand::class)->assertSuccessful();
    Event::assertDispatched(ApprovalDigestQueued::class);
});

it('resolves every registered approver key and evaluates conditions', function (): void {
    $fixture = TwoTenantFixture::create();
    $admin = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);
    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);
    ActsAsRole::perform('vice_principal', $fixture->orgA, $fixture->tenantA['branch1']);
    ActsAsRole::perform('hr_manager', $fixture->orgA, $fixture->tenantA['branch1']);
    ActsAsRole::perform('accountant', $fixture->orgA, $fixture->tenantA['branch1']);
    ActsAsRole::perform('exam_controller', $fixture->orgA, $fixture->tenantA['branch1']);
    $owner = ActsAsRole::perform('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $request = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Resolver sweep', 'amount' => 50],
        title: 'Resolvers',
        branchId: $fixture->tenantA['branch1']->id,
    );

    $step = $request->steps()->firstOrFail();
    /** @var ApproverResolverRegistry $registry */
    $registry = app(ApproverResolverRegistry::class);

    foreach ($registry->keys() as $key) {
        /** @var ApproverResolver $resolver */
        $resolver = $registry->get($key);
        expect($resolver->key())->toBe($key);

        $config = match ($key) {
            'named_role' => ['role_slug' => 'principal'],
            'user' => ['user_id' => (int) $owner->id],
            default => [],
        };

        $step->resolver_config = $config;
        $users = $resolver->resolve($request, $step);
        expect($users)->toBeArray();
    }

    $evaluator = app(ConditionEvaluator::class);
    expect($evaluator->passes(['field' => 'amount', 'op' => '>', 'value' => 10], ['amount' => 50]))->toBeTrue();
    expect($evaluator->passes(['field' => 'amount', 'op' => '<=', 'value' => 10], ['amount' => 50]))->toBeFalse();
    expect($evaluator->passes(['field' => 'days', 'op' => '>=', 'value' => 3], ['days' => 3]))->toBeTrue();
    expect($evaluator->passes(['field' => 'protected_field', 'op' => '=', 'value' => true], ['protected_field' => true]))->toBeTrue();
    expect($evaluator->passes(['field' => 'module', 'op' => 'in', 'value' => ['fee', 'attendance']], ['module' => 'fee']))->toBeTrue();
    expect($evaluator->passes(['field' => 'module', 'op' => 'not_in', 'value' => ['fee']], ['module' => 'attendance']))->toBeTrue();
    expect($evaluator->passes(['field' => 'amount', 'op' => '!=', 'value' => 1], ['amount' => 2]))->toBeTrue();
    expect($evaluator->passes(null, ['amount' => 1]))->toBeTrue();

    $lookup = app(DelegationLookup::class);
    expect($lookup->activeForDelegate((int) $admin->id))->toBeEmpty();
});

it('covers period unlock handler validation summary and callbacks', function (): void {
    $fixture = TwoTenantFixture::create();
    $accountant = ActsAsRole::perform('accountant', $fixture->orgA, $fixture->tenantA['branch1']);
    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);

    $lock = inBranch($fixture->orgA, $fixture->tenantA['branch1']->id, function () use ($accountant, $fixture) {
        return app(PeriodLockService::class)->lock(
            PeriodLockModule::Fee,
            $fixture->tenantA['branch1']->id,
            '2026-09-01',
            '2026-09-30',
            $accountant->id,
        );
    });

    /** @var PeriodUnlockHandler $handler */
    $handler = app(PeriodUnlockHandler::class);
    expect($handler->type())->toBe('period_unlock')
        ->and($handler->bulkApprovable())->toBeFalse()
        ->and($handler->allowsExpiry())->toBeFalse()
        ->and($handler->isMoneyType())->toBeFalse()
        ->and($handler->harmlessChanges())->toBeArray()
        ->and($handler->rules())->toHaveKey('duration_days');

    ActsAsRole::perform('accountant', $fixture->orgA, $fixture->tenantA['branch1'], user: $accountant);

    expect(static fn () => $handler->validateSubmission($accountant, [
        'module' => 'attendance',
        'period_lock_uuid' => $lock->uuid,
        'duration_days' => 2,
        'reason' => 'Module mismatch check',
    ], $fixture->tenantA['branch1']->id))->toThrow(DomainRuleViolation::class);

    $handler->validateSubmission($accountant, [
        'module' => 'fee',
        'period_lock_uuid' => $lock->uuid,
        'period_start' => '2026-09-01',
        'period_end' => '2026-09-30',
        'duration_days' => 2,
        'reason' => 'Valid unlock request body',
    ], $fixture->tenantA['branch1']->id);

    $snapshots = $handler->snapshotTargets([
        'module' => 'fee',
        'period_lock_uuid' => $lock->uuid,
        'duration_days' => 2,
        'reason' => 'snap',
    ], $fixture->tenantA['branch1']->id);
    expect($snapshots[0]['type'])->toBe('period_lock');

    $request = app(SubmitApprovalRequest::class)->execute(
        requester: $accountant,
        requestType: 'period_unlock',
        payload: [
            'module' => 'fee',
            'period_lock_uuid' => $lock->uuid,
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'duration_days' => 2,
            'reason' => 'Need fee correction window',
        ],
        title: 'Unlock fee',
        branchId: $fixture->tenantA['branch1']->id,
        subjectType: 'period_lock',
        subjectId: (int) $lock->id,
    );

    expect($handler->summary($request)['module'])->toBe('fee');
    $handler->onReturned($request);
    $handler->onRejected($request);
    $handler->onWithdrawn($request);

    $host = 'http://'.$fixture->tenantA['domain']->domain;
    $this->post($host.'/app/approval/period-unlock-requests', [
        'period_lock_uuid' => $lock->uuid,
        'duration_days' => 1,
        'reason' => 'Duplicate unlock attempt blocked or accepted',
    ]);
});

it('rejects via HTTP and lists inbox tabs for assignees', function (): void {
    $fixture = TwoTenantFixture::create();
    $admin = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);
    $principal = ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);
    $host = 'http://'.$fixture->tenantA['domain']->domain;

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $request = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Reject via HTTP'],
        title: 'Reject',
        branchId: $fixture->tenantA['branch1']->id,
    );

    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    $this->get($host.'/app/approval/inbox?tab=waiting')->assertOk();
    $this->get($host.'/app/approval/inbox?tab=delegated')->assertOk();
    $this->get($host.'/app/approval/inbox?tab=done&type=test_approval&age=stale')->assertOk();

    $this->post($host.'/app/approval/requests/'.$request->uuid.'/decide', [
        'decision' => 'rejected',
        'comment' => 'Not appropriate',
    ])->assertRedirect();

    expect($request->fresh()->status)->toBe(ApprovalRequestStatus::Rejected);
    $this->get($host.'/app/approval/inbox?tab=done')->assertOk();
});

it('runs bulk approve action including non-bulk types as failures', function (): void {
    $fixture = TwoTenantFixture::create();
    $accountant = ActsAsRole::perform('accountant', $fixture->orgA, $fixture->tenantA['branch1']);
    $principal = ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);

    $lock = inBranch($fixture->orgA, $fixture->tenantA['branch1']->id, function () use ($accountant, $fixture) {
        return app(PeriodLockService::class)->lock(
            PeriodLockModule::Attendance,
            $fixture->tenantA['branch1']->id,
            '2026-08-01',
            '2026-08-31',
            $accountant->id,
        );
    });

    ActsAsRole::perform('accountant', $fixture->orgA, $fixture->tenantA['branch1'], user: $accountant);
    $periodRequest = app(SubmitApprovalRequest::class)->execute(
        requester: $accountant,
        requestType: 'period_unlock',
        payload: [
            'module' => 'attendance',
            'period_lock_uuid' => $lock->uuid,
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'duration_days' => 1,
            'reason' => 'Bulk should refuse period unlock',
        ],
        title: 'No bulk',
        branchId: $fixture->tenantA['branch1']->id,
    );

    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    $result = app(BulkApprove::class)->execute($principal, [$periodRequest->uuid, 999999]);
    expect($result['approved'])->toBeEmpty()
        ->and($result['failed'])->not->toBeEmpty();
});

it('exercises enum helpers used by screens', function (): void {
    expect(ApprovalRequestStatus::Pending->label())->toBeString()
        ->and(ApprovalRequestStatus::Pending->isTerminal())->toBeFalse()
        ->and(ApprovalRequestStatus::Approved->isTerminal())->toBeTrue()
        ->and(ApprovalRequestStatus::Pending->canWithdraw())->toBeTrue()
        ->and(ApprovalRequestStatus::Rejected->canWithdraw())->toBeFalse();
});
