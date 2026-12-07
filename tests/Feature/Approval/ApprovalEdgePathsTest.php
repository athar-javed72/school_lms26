<?php

declare(strict_types=1);

use Modules\Approval\Actions\ApplyApprovalRequest;
use Modules\Approval\Actions\DecideApprovalStep;
use Modules\Approval\Actions\SaveWorkflowVersion;
use Modules\Approval\Actions\SubmitApprovalRequest;
use Modules\Approval\Actions\WithdrawApprovalRequest;
use Modules\Approval\Approval\PeriodUnlockHandler;
use Modules\Approval\Enums\ApprovalActionType;
use Modules\Approval\Enums\ApprovalRequestStatus;
use Modules\Approval\Enums\ApprovalStepMode;
use Modules\Approval\Enums\ApprovalStepStatus;
use Modules\Approval\Models\ApprovalWorkflow;
use Modules\Approval\Policies\ApprovalDelegationPolicy;
use Modules\Approval\Policies\ApprovalRequestPolicy;
use Modules\Approval\Policies\ApprovalWorkflowPolicy;
use Modules\Approval\Services\ApprovalTypeRegistry;
use Modules\Approval\Services\ApproverResolverRegistry;
use Modules\Approval\Services\WorkflowResolver;
use Modules\Core\Enums\PeriodLockModule;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Services\PeriodLockService;
use Modules\Identity\Models\User;
use Tests\Support\ActsAsRole;
use Tests\Support\RegistersTestApprovalType;
use Tests\Support\TestApprovalHandler;
use Tests\Support\TwoTenantFixture;

beforeEach(function (): void {
    RegistersTestApprovalType::register();
});

it('requires comments on reject and blocks decide without an active step', function (): void {
    $fixture = TwoTenantFixture::create();
    $admin = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);
    $principal = ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $request = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Comment required'],
        title: 'Comment',
        branchId: $fixture->tenantA['branch1']->id,
    );

    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    expect(static fn () => app(DecideApprovalStep::class)->execute(
        $request,
        $principal,
        ApprovalActionType::Rejected,
        null,
    ))->toThrow(DomainRuleViolation::class);

    $request->steps()->update(['status' => ApprovalStepStatus::Approved->value]);
    expect(static fn () => app(DecideApprovalStep::class)->execute(
        $request->fresh(),
        $principal,
        ApprovalActionType::Approved,
    ))->toThrow(DomainRuleViolation::class);
});

it('requires every assignee when step mode is all', function (): void {
    $fixture = TwoTenantFixture::create();
    $admin = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);
    $principal = ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);
    $principal2 = ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    app(SaveWorkflowVersion::class)->execute(
        actor: $admin,
        requestType: 'test_approval',
        steps: [[
            'name' => 'All principals',
            'resolver_type' => 'named_role',
            'resolver_config' => ['role_slug' => 'principal'],
            'mode' => 'all',
        ]],
        branchId: null,
    );

    $request = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Mode all path'],
        title: 'All',
        branchId: $fixture->tenantA['branch1']->id,
    );

    $step = $request->steps()->firstOrFail();
    expect($step->assignees)->toHaveCount(2)
        ->and($step->mode)->toBe(ApprovalStepMode::All);

    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    $afterFirst = app(DecideApprovalStep::class)->execute($request->fresh(), $principal, ApprovalActionType::Approved);
    expect($afterFirst->status)->toBe(ApprovalRequestStatus::Pending);

    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal2);
    $final = app(DecideApprovalStep::class)->execute($request->fresh(), $principal2, ApprovalActionType::Approved);
    expect($final->status)->toBe(ApprovalRequestStatus::Approved);
});

it('resolves period locks by dates and applies unlock idempotently', function (): void {
    $fixture = TwoTenantFixture::create();
    $accountant = ActsAsRole::perform('accountant', $fixture->orgA, $fixture->tenantA['branch1']);
    $principal = ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);

    $lock = inBranch($fixture->orgA, $fixture->tenantA['branch1']->id, function () use ($accountant, $fixture) {
        return app(PeriodLockService::class)->lock(
            PeriodLockModule::Examination,
            $fixture->tenantA['branch1']->id,
            '2026-07-01',
            '2026-07-31',
            $accountant->id,
        );
    });

    /** @var PeriodUnlockHandler $handler */
    $handler = app(PeriodUnlockHandler::class);

    expect(static fn () => $handler->validateSubmission($accountant, [
        'module' => 'examination',
        'period_start' => '2025-01-01',
        'period_end' => '2025-01-31',
        'duration_days' => 1,
        'reason' => 'Missing lock should fail',
    ], $fixture->tenantA['branch1']->id))->toThrow(DomainRuleViolation::class);

    ActsAsRole::perform('accountant', $fixture->orgA, $fixture->tenantA['branch1'], user: $accountant);
    $request = app(SubmitApprovalRequest::class)->execute(
        requester: $accountant,
        requestType: 'period_unlock',
        payload: [
            'module' => 'examination',
            'period_start' => '2026-07-01',
            'period_end' => '2026-07-31',
            'duration_days' => 2,
            'reason' => 'Resolve by period dates without uuid',
        ],
        title: 'Exam unlock',
        branchId: $fixture->tenantA['branch1']->id,
    );

    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    $approved = app(DecideApprovalStep::class)->execute($request->fresh(), $principal, ApprovalActionType::Approved);
    expect($approved->status)->toBe(ApprovalRequestStatus::Approved);

    // Idempotent apply when already unlocked for this request.
    $again = app(ApplyApprovalRequest::class)->execute($approved->fresh());
    expect($again->status)->toBe(ApprovalRequestStatus::Approved)
        ->and($again->applied_at)->not->toBeNull();

    expect($handler->snapshotTargets([
        'module' => 'examination',
        'period_start' => '2026-07-01',
        'period_end' => '2026-07-31',
        'duration_days' => 1,
        'reason' => 'snap dates',
    ], $fixture->tenantA['branch1']->id))->not->toBeEmpty();
});

it('covers registries policies workflow resolver and withdraw edge cases', function (): void {
    $fixture = TwoTenantFixture::create();
    $admin = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);
    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);
    $owner = ActsAsRole::perform('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $request = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Registry paths'],
        title: 'Reg',
        branchId: $fixture->tenantA['branch1']->id,
    );

    /** @var ApprovalTypeRegistry $types */
    $types = app(ApprovalTypeRegistry::class);
    expect($types->has('test_approval'))->toBeTrue()
        ->and($types->all())->not->toBeEmpty()
        ->and($types->get('test_approval')->type)->toBe('test_approval');

    /** @var ApproverResolverRegistry $resolvers */
    $resolvers = app(ApproverResolverRegistry::class);
    expect($resolvers->has('principal_of_branch'))->toBeTrue()
        ->and(static fn () => $resolvers->get('missing_resolver'))->toThrow(InvalidArgumentException::class);

    $orgDefault = app(WorkflowResolver::class)->resolve('test_approval', null);
    $branchOverride = app(SaveWorkflowVersion::class)->execute(
        actor: $admin,
        requestType: 'test_approval',
        steps: [[
            'name' => 'Owner',
            'resolver_type' => 'owner',
            'mode' => 'any',
        ]],
        branchId: $fixture->tenantA['branch1']->id,
        name: 'Branch chain',
    );
    $resolved = app(WorkflowResolver::class)->resolve('test_approval', $fixture->tenantA['branch1']->id);
    expect($resolved->id)->toBe($branchOverride->id)
        ->and($orgDefault->id)->not->toBe($branchOverride->id);

    expect(static fn () => app(SaveWorkflowVersion::class)->execute(
        actor: $admin,
        requestType: 'test_approval',
        steps: [[
            'name' => 'Bad',
            'resolver_type' => 'not_registered_resolver',
            'mode' => 'any',
        ]],
        branchId: null,
    ))->toThrow(DomainRuleViolation::class);

    $policy = app(ApprovalRequestPolicy::class);
    expect($policy->viewAny($admin))->toBeTrue()
        ->and($policy->view($admin, $request))->toBeTrue()
        ->and($policy->approve($admin))->toBeBool()
        ->and($policy->accessInbox($admin))->toBeTrue()
        ->and($policy->viewOwn($admin))->toBeTrue()
        ->and($policy->withdraw($admin, $request))->toBeTrue();

    $workflowPolicy = app(ApprovalWorkflowPolicy::class);
    $workflow = ApprovalWorkflow::query()->where('request_type', 'test_approval')->where('is_active', true)->firstOrFail();
    expect($workflowPolicy->viewAny($admin))->toBeTrue()
        ->and($workflowPolicy->update($admin, $workflow))->toBeTrue()
        ->and($workflowPolicy->create($admin))->toBeTrue();

    $delegationPolicy = app(ApprovalDelegationPolicy::class);
    expect($delegationPolicy->viewAny($admin))->toBeTrue()
        ->and($delegationPolicy->create($admin))->toBeTrue()
        ->and($delegationPolicy->createForOthers($admin))->toBeBool();

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $withdrawn = app(WithdrawApprovalRequest::class)->execute($request->fresh(), $admin);
    expect($withdrawn->status)->toBe(ApprovalRequestStatus::Withdrawn);
    expect(static fn () => app(WithdrawApprovalRequest::class)->execute($withdrawn->fresh(), $admin))
        ->toThrow(DomainRuleViolation::class);

    expect($owner)->toBeInstanceOf(User::class);
    TestApprovalHandler::reset();
});
