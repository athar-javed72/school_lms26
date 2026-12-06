<?php

declare(strict_types=1);

use Modules\Approval\Actions\ApplyApprovalRequest;
use Modules\Approval\Actions\DecideApprovalStep;
use Modules\Approval\Actions\DelegateApprovals;
use Modules\Approval\Actions\ResubmitApprovalRequest;
use Modules\Approval\Actions\SaveWorkflowVersion;
use Modules\Approval\Actions\SubmitApprovalRequest;
use Modules\Approval\Actions\WithdrawApprovalRequest;
use Modules\Approval\Enums\ApprovalActionType;
use Modules\Approval\Enums\ApprovalRequestStatus;
use Modules\Approval\Enums\ApprovalStepStatus;
use Modules\Approval\Models\ApprovalRequest;
use Modules\Approval\Models\ApprovalWorkflow;
use Modules\Approval\Services\ConditionEvaluator;
use Modules\Core\Enums\PeriodLockModule;
use Modules\Core\Enums\PeriodLockStatus;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Models\PeriodLock;
use Modules\Core\Services\PeriodLockService;
use Modules\Identity\Models\User;
use Tests\Support\ActsAsRole;
use Tests\Support\RegistersTestApprovalType;
use Tests\Support\TestApprovalHandler;
use Tests\Support\TwoTenantFixture;

beforeEach(function (): void {
    RegistersTestApprovalType::register();
});

it('rejects invalid submit payload', function (): void {
    $fixture = TwoTenantFixture::create();
    $admin = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);

    expect(static fn () => app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'x'],
        title: 'Bad',
        branchId: $fixture->tenantA['branch1']->id,
    ))->toThrow(DomainRuleViolation::class);
});

it('approves a single-step request and applies', function (): void {
    $fixture = TwoTenantFixture::create();
    $admin = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);
    $principal = ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);

    $request = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Please approve', 'amount' => 100],
        title: 'Test request',
        branchId: $fixture->tenantA['branch1']->id,
    );

    expect($request->status)->toBe(ApprovalRequestStatus::Pending);
    expect($request->steps->firstWhere('resolver_type', 'owner')?->status)->toBe(ApprovalStepStatus::Skipped);

    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    $result = app(DecideApprovalStep::class)->execute($request, $principal, ApprovalActionType::Approved);

    expect($result->status)->toBe(ApprovalRequestStatus::Approved);
    expect($result->applied_at)->not->toBeNull();
    expect(TestApprovalHandler::$applyCalls)->toBe(1);
});

it('runs a two-step flow when amount exceeds threshold', function (): void {
    $fixture = TwoTenantFixture::create();
    $admin = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);
    $principal = ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);
    $owner = ActsAsRole::perform('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $request = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Large amount', 'amount' => 5000],
        title: 'Big',
        branchId: $fixture->tenantA['branch1']->id,
    );

    expect($request->steps->firstWhere('resolver_type', 'owner')?->status)->toBe(ApprovalStepStatus::Pending);

    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    $afterFirst = app(DecideApprovalStep::class)->execute($request, $principal, ApprovalActionType::Approved);
    expect($afterFirst->status)->toBe(ApprovalRequestStatus::Pending);

    ActsAsRole::perform('org_owner', $fixture->orgA, $fixture->tenantA['branch1'], user: $owner);
    $final = app(DecideApprovalStep::class)->execute($afterFirst->fresh(), $owner, ApprovalActionType::Approved);
    expect($final->status)->toBe(ApprovalRequestStatus::Approved);
});

it('rejects and ends the request', function (): void {
    $fixture = TwoTenantFixture::create();
    $admin = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);
    $principal = ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $request = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Reject me'],
        title: 'Reject',
        branchId: $fixture->tenantA['branch1']->id,
    );

    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    $result = app(DecideApprovalStep::class)->execute($request, $principal, ApprovalActionType::Rejected, 'Not allowed');

    expect($result->status)->toBe(ApprovalRequestStatus::Rejected);
});

it('returns then resubmits restarting at step 1', function (): void {
    $fixture = TwoTenantFixture::create();
    $admin = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);
    $principal = ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $request = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Return me'],
        title: 'Return',
        branchId: $fixture->tenantA['branch1']->id,
    );

    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    $returned = app(DecideApprovalStep::class)->execute($request, $principal, ApprovalActionType::Returned, 'Fix note');
    expect($returned->status)->toBe(ApprovalRequestStatus::Returned);

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $resubmitted = app(ResubmitApprovalRequest::class)->execute($returned, $admin, ['note' => 'Fixed note']);
    expect($resubmitted->status)->toBe(ApprovalRequestStatus::Pending);
    expect($resubmitted->current_step_order)->toBe(1);
});

it('allows withdraw while pending', function (): void {
    $fixture = TwoTenantFixture::create();
    $admin = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);
    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $request = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Withdraw me'],
        title: 'Withdraw',
        branchId: $fixture->tenantA['branch1']->id,
    );

    $withdrawn = app(WithdrawApprovalRequest::class)->execute($request, $admin);
    expect($withdrawn->status)->toBe(ApprovalRequestStatus::Withdrawn);
});

it('marks apply_failed when revalidation fails', function (): void {
    $fixture = TwoTenantFixture::create();
    $admin = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);
    $principal = ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $request = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Will fail apply'],
        title: 'Fail',
        branchId: $fixture->tenantA['branch1']->id,
    );

    TestApprovalHandler::$applyShouldFail = true;

    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    $result = app(DecideApprovalStep::class)->execute($request, $principal, ApprovalActionType::Approved);

    expect($result->status)->toBe(ApprovalRequestStatus::ApplyFailed);
    expect($result->apply_error)->not->toBeNull();
});

it('fails apply when snapshot version changed unless harmless', function (): void {
    $fixture = TwoTenantFixture::create();
    $admin = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);
    $principal = ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);

    $lock = inBranch($fixture->orgA, $fixture->tenantA['branch1']->id, function () use ($admin, $fixture) {
        return app(PeriodLockService::class)->lock(
            PeriodLockModule::Attendance,
            $fixture->tenantA['branch1']->id,
            '2026-11-01',
            '2026-11-30',
            $admin->id,
        );
    });

    // Stale fingerprint forces apply_failed (MySQL DATETIME second precision makes same-second bumps unreliable).
    TestApprovalHandler::$snapshots = [[
        'type' => 'period_lock',
        'id' => (int) $lock->id,
        'version' => '2000-01-01 00:00:00.000000',
    ]];

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $request = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Snapshot'],
        title: 'Snap',
        branchId: $fixture->tenantA['branch1']->id,
    );

    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    $failed = app(DecideApprovalStep::class)->execute($request->fresh(), $principal, ApprovalActionType::Approved);
    expect($failed->status)->toBe(ApprovalRequestStatus::ApplyFailed);

    // Harmless path
    TestApprovalHandler::reset();
    RegistersTestApprovalType::register();
    TestApprovalHandler::$harmless = ['period_lock'];
    TestApprovalHandler::$snapshots = [[
        'type' => 'period_lock',
        'id' => (int) $lock->id,
        'version' => 'stale',
    ]];

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $request2 = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Harmless'],
        title: 'Harmless',
        branchId: $fixture->tenantA['branch1']->id,
    );

    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    $ok = app(DecideApprovalStep::class)->execute($request2, $principal, ApprovalActionType::Approved);
    expect($ok->status)->toBe(ApprovalRequestStatus::Approved);
});

it('apply is idempotent on retry', function (): void {
    $fixture = TwoTenantFixture::create();
    $admin = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);
    $principal = ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $request = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Idempotent'],
        title: 'Idem',
        branchId: $fixture->tenantA['branch1']->id,
    );

    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    $approved = app(DecideApprovalStep::class)->execute($request, $principal, ApprovalActionType::Approved);
    expect(TestApprovalHandler::$applyCalls)->toBe(1);

    app(ApplyApprovalRequest::class)->execute($approved->fresh());
    expect(TestApprovalHandler::$applyCalls)->toBe(1);
});

it('blocks decide without permission or without assignee resolution (DEC-54)', function (): void {
    $fixture = TwoTenantFixture::create();
    $admin = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);
    $principal = ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);
    $teacher = ActsAsRole::perform('subject_teacher', $fixture->orgA, $fixture->tenantA['branch1']);

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $request = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'DEC-54'],
        title: 'Perm',
        branchId: $fixture->tenantA['branch1']->id,
    );

    // Teacher is not assignee
    ActsAsRole::perform('subject_teacher', $fixture->orgA, $fixture->tenantA['branch1'], user: $teacher);
    expect(static fn () => app(DecideApprovalStep::class)->execute($request, $teacher, ApprovalActionType::Approved))
        ->toThrow(DomainRuleViolation::class);

    // Admin has view but is requester (SOD/self) and not principal assignee for decide without being assignee
    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    expect(static fn () => app(DecideApprovalStep::class)->execute($request->fresh(), $admin, ApprovalActionType::Approved))
        ->toThrow(DomainRuleViolation::class);

    expect($principal)->not->toBeNull();
});

it('removes requester from assignees and escalates empty steps (BR-APR-01 / BR-APR-04)', function (): void {
    $fixture = TwoTenantFixture::create();
    $principal = ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);
    $owner = ActsAsRole::perform('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);

    // Principal submits — removed from step 1; escalates to owner step if amount high, else principal escalation
    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    $request = app(SubmitApprovalRequest::class)->execute(
        requester: $principal,
        requestType: 'test_approval',
        payload: ['note' => 'Self', 'amount' => 5000],
        title: 'Self',
        branchId: $fixture->tenantA['branch1']->id,
    );

    $step1 = $request->steps->firstWhere('step_order', 1);
    expect($step1->status)->toBe(ApprovalStepStatus::Escalated);

    ActsAsRole::perform('org_owner', $fixture->orgA, $fixture->tenantA['branch1'], user: $owner);
    $approved = app(DecideApprovalStep::class)->execute($request->fresh(), $owner, ApprovalActionType::Approved);
    expect($approved->status)->toBe(ApprovalRequestStatus::Approved);
});

it('records delegation on decide', function (): void {
    $fixture = TwoTenantFixture::create();
    $admin = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);
    $principal = ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);
    $delegate = ActsAsRole::perform('hr_manager', $fixture->orgA, $fixture->tenantA['branch1']);

    // Give delegate approve permission via principal-like: use org_owner as delegate instead
    $delegate = ActsAsRole::perform('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);

    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    app(DelegateApprovals::class)->execute(
        delegator: $principal,
        delegate: $delegate,
        startsOn: now()->toImmutable()->startOfDay(),
        endsOn: now()->toImmutable()->addDays(3)->startOfDay(),
        reason: 'Leave',
        requestTypes: ['test_approval'],
    );

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $request = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Delegated'],
        title: 'Delegated',
        branchId: $fixture->tenantA['branch1']->id,
    );

    ActsAsRole::perform('org_owner', $fixture->orgA, $fixture->tenantA['branch1'], user: $delegate);
    $result = app(DecideApprovalStep::class)->execute($request, $delegate, ApprovalActionType::Approved);
    expect($result->status)->toBe(ApprovalRequestStatus::Approved);

    $action = $result->actions->firstWhere('action', ApprovalActionType::Approved);
    expect($action?->on_behalf_of_user_id)->toBe($principal->id);
});

it('evaluates conditions for amount thresholds', function (): void {
    $evaluator = app(ConditionEvaluator::class);
    expect($evaluator->passes(['field' => 'amount', 'op' => '>', 'value' => 1000], ['amount' => 500]))->toBeFalse();
    expect($evaluator->passes(['field' => 'amount', 'op' => '>', 'value' => 1000], ['amount' => 1500]))->toBeTrue();
    expect($evaluator->passes(['field' => 'module', 'op' => 'in', 'value' => ['fee']], ['module' => 'fee']))->toBeTrue();
});

it('creates a new workflow version while in-flight requests keep the old version', function (): void {
    $fixture = TwoTenantFixture::create();
    $admin = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);
    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $request = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Version pin'],
        title: 'Version',
        branchId: $fixture->tenantA['branch1']->id,
    );

    $v1 = $request->workflow_version;

    $saved = app(SaveWorkflowVersion::class)->execute(
        actor: $admin,
        requestType: 'test_approval',
        steps: [
            ['name' => 'Only owner', 'resolver_type' => 'owner', 'mode' => 'any'],
        ],
        branchId: null,
    );

    expect($saved->version)->toBe($v1 + 1);
    expect($request->fresh()->workflow_version)->toBe($v1);
    expect(ApprovalWorkflow::query()->where('request_type', 'test_approval')->where('is_active', true)->count())->toBe(1);
});
