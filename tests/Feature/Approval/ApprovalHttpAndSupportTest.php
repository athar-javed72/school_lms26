<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Modules\Approval\Actions\BulkApprove;
use Modules\Approval\Actions\DecideApprovalStep;
use Modules\Approval\Actions\DelegateApprovals;
use Modules\Approval\Actions\RevokeDelegation;
use Modules\Approval\Actions\SaveWorkflowVersion;
use Modules\Approval\Actions\SubmitApprovalRequest;
use Modules\Approval\Approval\PeriodUnlockHandler;
use Modules\Approval\Contributions\PendingApprovalsAttentionProvider;
use Modules\Approval\Enums\ApprovalActionType;
use Modules\Approval\Enums\ApprovalAssigneeStatus;
use Modules\Approval\Enums\ApprovalRequestStatus;
use Modules\Approval\Enums\ApprovalStepMode;
use Modules\Approval\Enums\ApprovalStepStatus;
use Modules\Approval\Events\ApprovalDigestQueued;
use Modules\Approval\Models\ApprovalDelegation;
use Modules\Approval\Models\ApprovalRequest;
use Modules\Approval\Models\ApprovalStepAssignee;
use Modules\Approval\Models\ApprovalWorkflow;
use Modules\Approval\Services\ConditionEvaluator;
use Modules\Approval\Services\DelegationLookup;
use Modules\Approval\Services\Resolvers\NamedRole;
use Modules\Approval\Services\Resolvers\UserResolver;
use Modules\Core\Enums\PeriodLockModule;
use Modules\Core\Enums\PeriodLockStatus;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Services\PeriodLockService;
use Modules\Core\Tenancy\Tenancy;
use Tests\Support\ActsAsRole;
use Tests\Support\RegistersTestApprovalType;
use Tests\Support\TwoTenantFixture;

beforeEach(function (): void {
    RegistersTestApprovalType::register();
});

it('covers inbox tabs, decide, withdraw, bulk approve, workflows and delegations over HTTP', function (): void {
    $fixture = TwoTenantFixture::create();
    $admin = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);
    $principal = ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);
    $host = 'http://'.$fixture->tenantA['domain']->domain;

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $request = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'HTTP flows'],
        title: 'HTTP',
        branchId: $fixture->tenantA['branch1']->id,
    );

    $workflow = ApprovalWorkflow::query()
        ->where('request_type', 'test_approval')
        ->where('is_active', true)
        ->firstOrFail();

    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);

    $this->get($host.'/app/approval/inbox?tab=waiting')->assertOk();
    $this->get($host.'/app/approval/inbox?tab=delegated')->assertOk();
    $this->get($host.'/app/approval/inbox?tab=done&type=test_approval&branch='.$fixture->tenantA['branch1']->id.'&age=stale')
        ->assertOk();

    $this->post($host.'/app/approval/requests/'.$request->uuid.'/decide', [
        'decision' => 'approved',
        'comment' => 'Looks good',
    ])->assertRedirect();

    expect($request->fresh()?->status)->toBe(ApprovalRequestStatus::Approved);

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $pending = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Bulk me'],
        title: 'Bulk',
        branchId: $fixture->tenantA['branch1']->id,
    );

    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    $this->post($host.'/app/approval/requests/bulk-approve', [
        'request_ids' => [$pending->uuid, 'missing-uuid'],
        'comment' => 'Bulk',
    ])->assertRedirect();

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $toWithdraw = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Withdraw HTTP'],
        title: 'W',
        branchId: $fixture->tenantA['branch1']->id,
    );
    $this->post($host.'/app/approval/requests/'.$toWithdraw->uuid.'/withdraw')->assertRedirect();
    expect($toWithdraw->fresh()?->status)->toBe(ApprovalRequestStatus::Withdrawn);

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $toReturn = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Return HTTP'],
        title: 'R',
        branchId: $fixture->tenantA['branch1']->id,
    );
    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    $this->post($host.'/app/approval/requests/'.$toReturn->uuid.'/decide', [
        'decision' => 'returned',
        'comment' => 'Please revise the note',
    ])->assertRedirect();

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $this->post($host.'/app/approval/requests/'.$toReturn->uuid.'/resubmit')->assertRedirect();

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $this->post($host.'/app/approval/workflows', [
        'request_type' => 'test_approval',
        'branch_id' => $fixture->tenantA['branch1']->id,
    ])->assertRedirect();

    $this->put($host.'/app/approval/workflows/'.$workflow->uuid, [
        'name' => 'Updated workflow',
        'steps' => [
            [
                'name' => 'Owner only',
                'resolver_type' => 'owner',
                'mode' => 'any',
            ],
        ],
    ])->assertRedirect();

    $delegate = ActsAsRole::perform('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);
    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    $this->post($host.'/app/approval/delegations', [
        'delegate_user_id' => $delegate->id,
        'starts_on' => now()->toDateString(),
        'ends_on' => now()->addDays(5)->toDateString(),
        'reason' => 'Coverage leave window',
        'request_types' => ['test_approval'],
    ])->assertRedirect();

    $delegation = ApprovalDelegation::query()
        ->where('delegator_user_id', $principal->id)
        ->where('delegate_user_id', $delegate->id)
        ->latest('id')
        ->firstOrFail();

    $this->delete($host.'/app/approval/delegations/'.$delegation->uuid)->assertRedirect();
    expect($delegation->fresh()?->revoked_at)->not->toBeNull();
});

it('runs digest, attention, bulk/revoke actions, resolvers and period unlock edge paths', function (): void {
    Event::fake([ApprovalDigestQueued::class]);

    $fixture = TwoTenantFixture::create();
    $admin = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);
    $principal = ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);
    $owner = ActsAsRole::perform('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);
    $accountant = ActsAsRole::perform('accountant', $fixture->orgA, $fixture->tenantA['branch1']);

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $request = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Support paths'],
        title: 'Support',
        branchId: $fixture->tenantA['branch1']->id,
    );

    ApprovalStepAssignee::query()
        ->whereHas('step', static fn ($q) => $q->where('approval_request_id', $request->id))
        ->update(['created_at' => now()->subDays(2)]);

    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    Tenancy::current()->userId = (int) $principal->id;
    expect(app(PendingApprovalsAttentionProvider::class)->items())->not->toBeEmpty();

    $this->artisan('approvals:daily-digest')->assertSuccessful();
    Event::assertDispatched(ApprovalDigestQueued::class);

    $bulk = app(BulkApprove::class)->execute($principal, [$request->uuid, 999999]);
    expect($bulk['approved'])->toContain($request->uuid)
        ->and($bulk['failed'])->not->toBeEmpty();

    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    $delegation = app(DelegateApprovals::class)->execute(
        delegator: $principal,
        delegate: $owner,
        startsOn: now()->toImmutable()->startOfDay(),
        endsOn: now()->toImmutable()->addDays(2)->startOfDay(),
        reason: 'Coverage',
        requestTypes: ['test_approval'],
    );
    $revoked = app(RevokeDelegation::class)->execute($delegation, $principal);
    expect($revoked->revoked_at)->not->toBeNull();
    expect(app(RevokeDelegation::class)->execute($revoked, $principal)->revoked_at)->not->toBeNull();

    $lookup = app(DelegationLookup::class);
    expect($lookup->activeForDelegate($owner->id, 'test_approval'))->toBeEmpty();
    expect($lookup->activeBetween((int) $principal->id, (int) $owner->id, 'test_approval'))->toBeNull();
    expect($lookup->actingForUserIds((int) $owner->id, 'test_approval'))->toContain((int) $owner->id);

    $evaluator = app(ConditionEvaluator::class);
    expect($evaluator->passes(['field' => 'amount', 'op' => '!=', 'value' => 1], ['amount' => 2]))->toBeTrue();
    expect($evaluator->passes(['field' => 'amount', 'op' => '<', 'value' => 10], ['amount' => 3]))->toBeTrue();
    expect($evaluator->passes(['field' => 'amount', 'op' => '<=', 'value' => 3], ['amount' => 3]))->toBeTrue();
    expect($evaluator->passes(['field' => 'module', 'op' => 'not_in', 'value' => ['fee']], ['module' => 'attendance']))->toBeTrue();
    expect($evaluator->passes(['field' => 'protected_field', 'op' => '=', 'value' => true], ['protected_field' => 1]))->toBeTrue();
    expect($evaluator->passes(['field' => 'x', 'op' => 'bogus', 'value' => 1], ['x' => 1]))->toBeFalse();
    expect($evaluator->passes(null, []))->toBeTrue();

    foreach ([
        ApprovalActionType::Approved,
        ApprovalAssigneeStatus::Pending,
        ApprovalRequestStatus::Pending,
        ApprovalStepMode::Any,
        ApprovalStepStatus::Pending,
    ] as $enum) {
        expect($enum->label())->toBeString()->not->toBeEmpty();
    }

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    app(SaveWorkflowVersion::class)->execute(
        actor: $admin,
        requestType: 'test_approval',
        steps: [
            [
                'name' => 'Named',
                'resolver_type' => 'named_role',
                'resolver_config' => ['role_slug' => 'principal'],
                'mode' => 'any',
            ],
            [
                'name' => 'Fixed user',
                'resolver_type' => 'user',
                'resolver_config' => ['user_id' => $principal->id],
                'mode' => 'all',
            ],
            [
                'name' => 'Accountant',
                'resolver_type' => 'accountant_of_branch',
                'mode' => 'any',
            ],
            [
                'name' => 'VP',
                'resolver_type' => 'vice_principal_of_branch',
                'mode' => 'any',
            ],
            [
                'name' => 'HR',
                'resolver_type' => 'hr_manager_of_branch',
                'mode' => 'any',
            ],
            [
                'name' => 'Exam',
                'resolver_type' => 'exam_controller_of_branch',
                'mode' => 'any',
            ],
            [
                'name' => 'Org admin',
                'resolver_type' => 'org_admin',
                'mode' => 'any',
            ],
        ],
        branchId: null,
    );

    $named = new NamedRole;
    $userResolver = new UserResolver;
    $dummyRequest = $request->fresh() ?? $request;
    $dummyStep = $dummyRequest->steps->first();
    expect($dummyStep)->not->toBeNull();
    $dummyStep->resolver_config = ['role_slug' => 'principal'];
    expect($named->key())->toBe('named_role');
    expect($named->resolve($dummyRequest, $dummyStep))->not->toBeEmpty();
    $dummyStep->resolver_config = ['user_id' => $principal->id];
    expect($userResolver->key())->toBe('user');
    expect($userResolver->resolve($dummyRequest, $dummyStep))->not->toBeEmpty();

    $lock = inBranch($fixture->orgA, $fixture->tenantA['branch1']->id, function () use ($accountant, $fixture) {
        return app(PeriodLockService::class)->lock(
            PeriodLockModule::Attendance,
            $fixture->tenantA['branch1']->id,
            now()->startOfMonth()->toDateString(),
            now()->endOfMonth()->toDateString(),
            $accountant->id,
        );
    });

    ActsAsRole::perform('accountant', $fixture->orgA, $fixture->tenantA['branch1'], user: $accountant);
    $unlock = app(SubmitApprovalRequest::class)->execute(
        requester: $accountant,
        requestType: 'period_unlock',
        payload: [
            'module' => 'attendance',
            'period_lock_uuid' => $lock->uuid,
            'period_start' => $lock->period_start->toDateString(),
            'period_end' => $lock->period_end->toDateString(),
            'duration_days' => 2,
            'reason' => 'Attendance correction window for paths',
        ],
        title: 'Unlock attendance',
        branchId: $fixture->tenantA['branch1']->id,
    );
    expect($unlock->status)->toBe(ApprovalRequestStatus::Pending);

    $handler = app(PeriodUnlockHandler::class);
    expect($handler->type())->toBe('period_unlock');
    expect($handler->summary($unlock)['module'])->toBe('attendance');
    expect($handler->bulkApprovable())->toBeFalse();
    expect($handler->allowsExpiry())->toBeFalse();
    expect($handler->isMoneyType())->toBeFalse();
    expect($handler->harmlessChanges())->toBe([]);
    $handler->onReturned($unlock);
    $handler->onRejected($unlock);
    $handler->onWithdrawn($unlock);

    expect(static fn () => $handler->validateSubmission($accountant, [
        'module' => 'fee',
        'period_lock_uuid' => $lock->uuid,
        'duration_days' => 1,
        'reason' => 'Mismatch module path',
    ], $fixture->tenantA['branch1']->id))->toThrow(DomainRuleViolation::class);

    inBranch($fixture->orgA, $fixture->tenantA['branch1']->id, function () use ($lock): void {
        $lock->forceFill(['status' => PeriodLockStatus::Unlocked])->save();
    });
    expect(static fn () => $handler->validateSubmission($accountant, [
        'module' => 'attendance',
        'period_lock_uuid' => $lock->uuid,
        'duration_days' => 1,
        'reason' => 'Already unlocked path',
    ], $fixture->tenantA['branch1']->id))->toThrow(DomainRuleViolation::class);

    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    Tenancy::current()->userId = (int) $principal->id;
    expect(app(PendingApprovalsAttentionProvider::class)->items())->toBeArray();
});

it('covers mode-all decide, reject, delegation guards, enums and factory states', function (): void {
    $fixture = TwoTenantFixture::create();
    $admin = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);
    $principalA = ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);
    $principalB = ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);
    $owner = ActsAsRole::perform('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    app(SaveWorkflowVersion::class)->execute(
        actor: $admin,
        requestType: 'test_approval',
        steps: [
            [
                'name' => 'All principals',
                'resolver_type' => 'principal_of_branch',
                'mode' => 'all',
            ],
        ],
        branchId: null,
    );

    $request = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Mode all'],
        title: 'All',
        branchId: $fixture->tenantA['branch1']->id,
    );

    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principalA);
    $mid = app(DecideApprovalStep::class)->execute($request, $principalA, ApprovalActionType::Approved);
    expect($mid->status)->toBe(ApprovalRequestStatus::Pending);

    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principalB);
    $done = app(DecideApprovalStep::class)->execute($mid->fresh(), $principalB, ApprovalActionType::Approved);
    expect($done->status)->toBe(ApprovalRequestStatus::Approved);

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    app(SaveWorkflowVersion::class)->execute(
        actor: $admin,
        requestType: 'test_approval',
        steps: [['name' => 'P', 'resolver_type' => 'principal_of_branch', 'mode' => 'any']],
        branchId: null,
    );
    $rejectable = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Reject path'],
        title: 'Reject',
        branchId: $fixture->tenantA['branch1']->id,
    );
    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principalA);
    $rejected = app(DecideApprovalStep::class)->execute($rejectable, $principalA, ApprovalActionType::Rejected, 'No');
    expect($rejected->status)->toBe(ApprovalRequestStatus::Rejected);

    expect(static fn () => app(DecideApprovalStep::class)->execute($rejected, $principalA, ApprovalActionType::Approved))
        ->toThrow(DomainRuleViolation::class);

    expect(static fn () => app(DelegateApprovals::class)->execute(
        $principalA,
        $principalA,
        now()->toImmutable()->startOfDay(),
        now()->toImmutable()->addDay()->startOfDay(),
        'x',
    ))->toThrow(DomainRuleViolation::class);

    expect(static fn () => app(DelegateApprovals::class)->execute(
        $principalA,
        $owner,
        now()->toImmutable()->addDays(3)->startOfDay(),
        now()->toImmutable()->startOfDay(),
        'bad dates',
    ))->toThrow(DomainRuleViolation::class);

    expect(static fn () => app(DelegateApprovals::class)->execute(
        $principalA,
        $owner,
        now()->toImmutable()->startOfDay(),
        now()->toImmutable()->addDay()->startOfDay(),
        '   ',
    ))->toThrow(DomainRuleViolation::class);

    $openDelegation = ApprovalDelegation::factory()->forTypes(['test_approval'])->create([
        'delegator_user_id' => $principalA->id,
        'delegate_user_id' => $owner->id,
    ]);
    expect($openDelegation->coversType('test_approval'))->toBeTrue()
        ->and($openDelegation->coversType('other'))->toBeFalse()
        ->and($openDelegation->isActiveOn(now()->toImmutable()))->toBeTrue();

    ApprovalDelegation::factory()->revoked()->create([
        'delegator_user_id' => $principalA->id,
        'delegate_user_id' => $owner->id,
    ]);

    ApprovalWorkflow::factory()->forType('custom_type')->inactive()->forBranch($fixture->tenantA['branch1']->id)->create();
    ApprovalRequest::factory()->pending()->create(['requester_user_id' => $admin->id]);
    ApprovalRequest::factory()->returned()->create(['requester_user_id' => $admin->id]);
    ApprovalRequest::factory()->approved()->create(['requester_user_id' => $admin->id]);

    foreach (ApprovalRequestStatus::cases() as $status) {
        expect($status->label())->toBeString();
        expect($status->isTerminal())->toBeIn([true, false]);
        expect($status->canWithdraw())->toBeIn([true, false]);
    }

    $accountant = ActsAsRole::perform('accountant', $fixture->orgA, $fixture->tenantA['branch1']);
    $feeLock = inBranch($fixture->orgA, $fixture->tenantA['branch1']->id, function () use ($accountant, $fixture) {
        return app(PeriodLockService::class)->lock(
            PeriodLockModule::Fee,
            $fixture->tenantA['branch1']->id,
            now()->startOfMonth()->toDateString(),
            now()->endOfMonth()->toDateString(),
            $accountant->id,
        );
    });
    ActsAsRole::perform('accountant', $fixture->orgA, $fixture->tenantA['branch1'], user: $accountant);
    $notBulkable = app(SubmitApprovalRequest::class)->execute(
        requester: $accountant,
        requestType: 'period_unlock',
        payload: [
            'module' => 'fee',
            'period_lock_uuid' => $feeLock->uuid,
            'period_start' => $feeLock->period_start->toDateString(),
            'period_end' => $feeLock->period_end->toDateString(),
            'duration_days' => 1,
            'reason' => 'Not bulkable period unlock attempt',
        ],
        title: 'No bulk',
        branchId: $fixture->tenantA['branch1']->id,
    );
    expect(app(BulkApprove::class)->execute($owner, [$notBulkable->uuid])['failed'])->not->toBeEmpty();

    expect(Gate::forUser($admin)->allows('viewAny', ApprovalWorkflow::class))->toBeTrue();
    expect(Gate::forUser($admin)->allows('create', ApprovalWorkflow::class))->toBeTrue();
    $wf = ApprovalWorkflow::query()->where('request_type', 'test_approval')->where('is_active', true)->firstOrFail();
    expect(Gate::forUser($admin)->allows('update', $wf))->toBeTrue();
    expect(Gate::forUser($admin)->allows('delete', $wf))->toBeTrue();
    expect(Gate::forUser($admin)->allows('view', $wf))->toBeTrue();

    expect(static fn () => app(SaveWorkflowVersion::class)->execute(
        actor: $admin,
        requestType: 'test_approval',
        steps: [['name' => 'Bad', 'resolver_type' => 'not_registered', 'mode' => 'any']],
    ))->toThrow(DomainRuleViolation::class);

    expect(static fn () => app(SaveWorkflowVersion::class)->execute(
        actor: $admin,
        requestType: 'test_approval',
        steps: [],
    ))->toThrow(DomainRuleViolation::class);
});
