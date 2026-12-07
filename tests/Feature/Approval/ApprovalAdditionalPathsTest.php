<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Modules\Approval\Actions\ApplyApprovalRequest;
use Modules\Approval\Actions\DecideApprovalStep;
use Modules\Approval\Actions\DelegateApprovals;
use Modules\Approval\Actions\ResubmitApprovalRequest;
use Modules\Approval\Actions\SaveWorkflowVersion;
use Modules\Approval\Actions\SubmitApprovalRequest;
use Modules\Approval\Actions\WithdrawApprovalRequest;
use Modules\Approval\Approval\PeriodUnlockHandler;
use Modules\Approval\Enums\ApprovalActionType;
use Modules\Approval\Enums\ApprovalAssigneeStatus;
use Modules\Approval\Enums\ApprovalRequestStatus;
use Modules\Approval\Enums\ApprovalStepStatus;
use Modules\Approval\Models\ApprovalRequest;
use Modules\Approval\Models\ApprovalRequestStep;
use Modules\Approval\Models\ApprovalStepAssignee;
use Modules\Approval\Models\ApprovalWorkflow;
use Modules\Approval\Services\AssigneeResolver;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Enums\PeriodLockModule;
use Modules\Core\Enums\PeriodLockStatus;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Services\PeriodLockService;
use Modules\Core\Support\Authorization\SeparationOfDuties;
use Modules\Core\Tenancy\Tenancy;
use Tests\Support\ActsAsRole;
use Tests\Support\RegistersTestApprovalType;
use Tests\Support\TestApprovalHandler;
use Tests\Support\TwoTenantFixture;

beforeEach(function (): void {
    RegistersTestApprovalType::register();
});

it('covers decide validation, sod, money, and late-delegation assignee paths', function (): void {
    $fixture = TwoTenantFixture::create();
    $admin = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);
    $principal = ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);
    $owner = ActsAsRole::perform('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);
    $host = 'http://'.$fixture->tenantA['domain']->domain;

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $request = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Decide edges'],
        title: 'Edges',
        branchId: $fixture->tenantA['branch1']->id,
    );

    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);

    expect(static fn () => app(DecideApprovalStep::class)->execute(
        $request,
        $principal,
        ApprovalActionType::Submitted,
    ))->toThrow(DomainRuleViolation::class);

    expect(static fn () => app(DecideApprovalStep::class)->execute(
        $request,
        $principal,
        ApprovalActionType::Rejected,
        null,
    ))->toThrow(DomainRuleViolation::class);

    expect(static fn () => app(DecideApprovalStep::class)->execute(
        $request,
        $principal,
        ApprovalActionType::Returned,
        '   ',
    ))->toThrow(DomainRuleViolation::class);

    TestApprovalHandler::$isMoneyType = true;
    Tenancy::current()->impersonatorId = (int) $owner->id;
    expect(static fn () => app(DecideApprovalStep::class)->execute(
        $request,
        $principal,
        ApprovalActionType::Approved,
    ))->toThrow(DomainRuleViolation::class);
    Tenancy::current()->impersonatorId = null;
    TestApprovalHandler::$isMoneyType = false;

    app(SeparationOfDuties::class)->register('SOD-TEST-BLOCK', static fn (): bool => false);
    $definition = app(\Modules\Approval\Services\ApprovalTypeRegistry::class)->get('test_approval');
    $blockedType = new \Modules\Approval\Data\ApprovalTypeDefinition(
        type: 'test_approval',
        handler: TestApprovalHandler::class,
        submitPermission: $definition->submitPermission,
        approvePermission: $definition->approvePermission,
        rejectPermission: $definition->rejectPermission,
        defaultSteps: $definition->defaultSteps,
        sodRules: ['SOD-TEST-BLOCK', 'SOD-MISSING'],
    );
    $registry = app(\Modules\Approval\Services\ApprovalTypeRegistry::class);
    $registry->register($blockedType);

    expect(app(AssigneeResolver::class)->isBlockedBySod($principal, $request))->toBe('SOD-TEST-BLOCK');
    expect(static fn () => app(DecideApprovalStep::class)->execute(
        $request,
        $principal,
        ApprovalActionType::Approved,
    ))->toThrow(DomainRuleViolation::class);

    // Restore clean type without blocking SOD
    RegistersTestApprovalType::register();
    $registry->register(new \Modules\Approval\Data\ApprovalTypeDefinition(
        type: 'test_approval',
        handler: TestApprovalHandler::class,
        submitPermission: 'approval.request.view',
        approvePermission: 'approval.request.approve',
        rejectPermission: 'approval.request.approve',
        defaultSteps: $definition->defaultSteps,
        sodRules: [],
    ));

    $orphaned = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'No active step'],
        title: 'Orphan',
        branchId: $fixture->tenantA['branch1']->id,
    );
    $orphaned->current_step_order = 99;
    $orphaned->save();
    expect(static fn () => app(DecideApprovalStep::class)->execute(
        $orphaned,
        $principal,
        ApprovalActionType::Approved,
    ))->toThrow(DomainRuleViolation::class);

    // Late delegation: delegate not listed as assignee yet
    $late = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Late delegate'],
        title: 'Late',
        branchId: $fixture->tenantA['branch1']->id,
    );
    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    app(DelegateApprovals::class)->execute(
        delegator: $principal,
        delegate: $owner,
        startsOn: now()->toImmutable()->startOfDay(),
        endsOn: now()->toImmutable()->addDays(2)->startOfDay(),
        reason: 'Late cover',
        requestTypes: ['test_approval'],
    );
    ActsAsRole::perform('org_owner', $fixture->orgA, $fixture->tenantA['branch1'], user: $owner);
    $viaDelegate = app(DecideApprovalStep::class)->execute($late, $owner, ApprovalActionType::Approved);
    expect($viaDelegate->status)->toBe(ApprovalRequestStatus::Approved);

    // HTTP decide/withdraw/resubmit DomainRuleViolation catch paths + index filters
    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $httpReq = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'HTTP catch'],
        title: 'Catch',
        branchId: $fixture->tenantA['branch1']->id,
    );
    $this->get($host.'/app/approval/requests?status=pending&type=test_approval')->assertOk();

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $this->post($host.'/app/approval/requests/'.$httpReq->uuid.'/decide', [
        'decision' => 'approved',
    ])->assertRedirect();

    $approved = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Cannot withdraw'],
        title: 'CW',
        branchId: $fixture->tenantA['branch1']->id,
    );
    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    app(DecideApprovalStep::class)->execute($approved, $principal, ApprovalActionType::Approved);
    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    // Force authorize by temporarily reopening status for catch path after authorize
    DB::table('approval_requests')->where('id', $approved->id)->update([
        'status' => ApprovalRequestStatus::Pending->value,
        'applied_at' => null,
        'withdrawn_at' => null,
    ]);
    // withdraw forbidden for non-requester
    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    expect(static fn () => app(WithdrawApprovalRequest::class)->execute($approved->fresh(), $principal))
        ->toThrow(DomainRuleViolation::class);

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    expect(static fn () => app(WithdrawApprovalRequest::class)->execute(
        ApprovalRequest::factory()->approved()->create(['requester_user_id' => $admin->id]),
        $admin,
    ))->toThrow(DomainRuleViolation::class);
});

it('covers resubmit guards, no-steps workflows, and apply snapshot edges', function (): void {
    $fixture = TwoTenantFixture::create();
    $admin = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);
    $principal = ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);
    $owner = ActsAsRole::perform('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);
    $teacher = ActsAsRole::perform('subject_teacher', $fixture->orgA, $fixture->tenantA['branch1']);
    $host = 'http://'.$fixture->tenantA['domain']->domain;

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $pending = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Not returned'],
        title: 'NR',
        branchId: $fixture->tenantA['branch1']->id,
    );

    expect(static fn () => app(ResubmitApprovalRequest::class)->execute($pending, $admin))
        ->toThrow(DomainRuleViolation::class);

    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    $returned = app(DecideApprovalStep::class)->execute($pending, $principal, ApprovalActionType::Returned, 'Fix');

    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    expect(static fn () => app(ResubmitApprovalRequest::class)->execute($returned, $principal))
        ->toThrow(DomainRuleViolation::class);

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    expect(static fn () => app(ResubmitApprovalRequest::class)->execute($returned, $admin, ['note' => 'x']))
        ->toThrow(DomainRuleViolation::class);

    // All steps skipped → no applicable steps on resubmit
    app(SaveWorkflowVersion::class)->execute(
        actor: $admin,
        requestType: 'test_approval',
        steps: [[
            'name' => 'Impossible',
            'resolver_type' => 'principal_of_branch',
            'mode' => 'any',
            'condition' => ['field' => 'amount', 'op' => '>', 'value' => 999999],
        ]],
        branchId: null,
    );

    // Pin returned request to new workflow that will skip all
    $active = ApprovalWorkflow::query()->where('request_type', 'test_approval')->where('is_active', true)->firstOrFail();
    $returned->approval_workflow_id = $active->id;
    $returned->workflow_version = $active->version;
    $returned->save();

    expect(static fn () => app(ResubmitApprovalRequest::class)->execute(
        $returned->fresh(),
        $admin,
        ['note' => 'Still skipped', 'amount' => 1],
    ))->toThrow(DomainRuleViolation::class);

    // Submit forbidden + no applicable steps
    ActsAsRole::perform('subject_teacher', $fixture->orgA, $fixture->tenantA['branch1'], user: $teacher);
    expect(static fn () => app(SubmitApprovalRequest::class)->execute(
        requester: $teacher,
        requestType: 'test_approval',
        payload: ['note' => 'Nope'],
        title: 'Nope',
        branchId: $fixture->tenantA['branch1']->id,
    ))->toThrow(DomainRuleViolation::class);

    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    app(SaveWorkflowVersion::class)->execute(
        actor: $admin,
        requestType: 'test_approval',
        steps: [[
            'name' => 'Impossible submit',
            'resolver_type' => 'principal_of_branch',
            'mode' => 'any',
            'condition' => ['field' => 'amount', 'op' => '>', 'value' => 999999],
        ]],
        branchId: null,
    );
    expect(static fn () => app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'No steps', 'amount' => 1],
        title: 'NoSteps',
        branchId: $fixture->tenantA['branch1']->id,
    ))->toThrow(DomainRuleViolation::class);

    // Restore usable workflow
    app(SaveWorkflowVersion::class)->execute(
        actor: $admin,
        requestType: 'test_approval',
        steps: [['name' => 'P', 'resolver_type' => 'principal_of_branch', 'mode' => 'any']],
        branchId: null,
    );

    // workflow_missing: orphan returned request from its workflow row
    $again = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Missing wf'],
        title: 'MW',
        branchId: $fixture->tenantA['branch1']->id,
    );
    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    $ret2 = app(DecideApprovalStep::class)->execute($again, $principal, ApprovalActionType::Returned, 'again');
    $wfId = (int) $ret2->approval_workflow_id;
    DB::statement('SET FOREIGN_KEY_CHECKS=0');
    DB::table('approval_workflow_steps')->where('approval_workflow_id', $wfId)->delete();
    DB::table('approval_workflows')->where('id', $wfId)->delete();
    DB::statement('SET FOREIGN_KEY_CHECKS=1');
    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    expect(static fn () => app(ResubmitApprovalRequest::class)->execute(
        $ret2->fresh(),
        $admin,
        ['note' => 'Broken wf'],
    ))->toThrow(DomainRuleViolation::class);

    app(SaveWorkflowVersion::class)->execute(
        actor: $admin,
        requestType: 'test_approval',
        steps: [['name' => 'P', 'resolver_type' => 'principal_of_branch', 'mode' => 'any']],
        branchId: null,
    );

    TestApprovalHandler::$snapshots = [
        'not-an-array',
        ['type' => '', 'id' => 0, 'version' => 'x'],
        ['type' => 'unknown_morph_type', 'id' => 1, 'version' => 'x'],
    ];
    $snapReq = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Unknown snap'],
        title: 'US',
        branchId: $fixture->tenantA['branch1']->id,
    );
    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    $failedUnknown = app(DecideApprovalStep::class)->execute($snapReq, $principal, ApprovalActionType::Approved);
    expect($failedUnknown->status)->toBe(ApprovalRequestStatus::ApplyFailed);

    TestApprovalHandler::reset();
    RegistersTestApprovalType::register();
    TestApprovalHandler::$snapshots = [
        ['type' => 'period_lock', 'id' => 99999999, 'version' => '2000-01-01 00:00:00'],
    ];
    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $missing = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Missing snap'],
        title: 'MS',
        branchId: $fixture->tenantA['branch1']->id,
    );
    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    $failedMissing = app(DecideApprovalStep::class)->execute($missing, $principal, ApprovalActionType::Approved);
    expect($failedMissing->status)->toBe(ApprovalRequestStatus::ApplyFailed);

    // Non-array _snapshots is ignored
    TestApprovalHandler::reset();
    RegistersTestApprovalType::register();
    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $badSnap = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Bad snaps shape'],
        title: 'BS',
        branchId: $fixture->tenantA['branch1']->id,
    );
    $payload = $badSnap->payload;
    $payload['_snapshots'] = 'not-array';
    $badSnap->payload = $payload;
    $badSnap->save();
    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    expect(app(DecideApprovalStep::class)->execute($badSnap->fresh(), $principal, ApprovalActionType::Approved)->status)
        ->toBe(ApprovalRequestStatus::Approved);

    // Idempotent apply when in-memory stale vs DB applied
    TestApprovalHandler::reset();
    RegistersTestApprovalType::register();
    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $idem = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Stale apply'],
        title: 'SA',
        branchId: $fixture->tenantA['branch1']->id,
    );
    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    $done = app(DecideApprovalStep::class)->execute($idem, $principal, ApprovalActionType::Approved);
    $stale = ApprovalRequest::query()->findOrFail($done->id);
    $stale->status = ApprovalRequestStatus::Pending;
    $stale->applied_at = null;
    app(ApplyApprovalRequest::class)->execute($stale);
    expect(TestApprovalHandler::$applyCalls)->toBe(1);

    // HTTP resubmit catch
    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $forHttp = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'HTTP return'],
        title: 'HR',
        branchId: $fixture->tenantA['branch1']->id,
    );
    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    app(DecideApprovalStep::class)->execute($forHttp, $principal, ApprovalActionType::Returned, 'http');
    // Corrupt payload via DB so resubmit validate fails after authorize
    DB::table('approval_requests')->where('id', $forHttp->id)->update([
        'payload' => json_encode(['note' => 'x']),
    ]);
    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $this->post($host.'/app/approval/requests/'.$forHttp->uuid.'/resubmit')->assertRedirect();

    expect(Gate::forUser($owner)->allows('view', $done->fresh()))->toBeTrue();
});

it('covers period unlock by dates, assignee escalation failure, and policy past-assignee view', function (): void {
    $fixture = TwoTenantFixture::create();
    $admin = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);
    $principal = ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);
    $accountant = ActsAsRole::perform('accountant', $fixture->orgA, $fixture->tenantA['branch1']);

    $lock = inBranch($fixture->orgA, $fixture->tenantA['branch1']->id, function () use ($accountant, $fixture) {
        return app(PeriodLockService::class)->lock(
            PeriodLockModule::Attendance,
            $fixture->tenantA['branch1']->id,
            '2026-10-01',
            '2026-10-31',
            $accountant->id,
        );
    });

    $handler = app(PeriodUnlockHandler::class);
    $payload = [
        'module' => 'attendance',
        'period_start' => '2026-10-01',
        'period_end' => '2026-10-31',
        'duration_days' => 3,
        'reason' => 'Resolve by dates path',
    ];
    $handler->validateSubmission($accountant, $payload, $fixture->tenantA['branch1']->id);
    $snaps = $handler->snapshotTargets($payload, $fixture->tenantA['branch1']->id);
    expect($snaps[0]['id'])->toBe((int) $lock->id);

    expect(static fn () => $handler->validateSubmission($accountant, [
        'module' => 'attendance',
        'period_start' => '2019-01-01',
        'period_end' => '2019-01-31',
        'duration_days' => 1,
        'reason' => 'Missing lock lookup',
    ], $fixture->tenantA['branch1']->id))->toThrow(DomainRuleViolation::class);

    ActsAsRole::perform('accountant', $fixture->orgA, $fixture->tenantA['branch1'], user: $accountant);
    $unlockReq = app(SubmitApprovalRequest::class)->execute(
        requester: $accountant,
        requestType: 'period_unlock',
        payload: [
            'module' => 'attendance',
            'period_start' => '2026-10-01',
            'period_end' => '2026-10-31',
            'duration_days' => 2,
            'reason' => 'Date based unlock request',
        ],
        title: 'Dates',
        branchId: $fixture->tenantA['branch1']->id,
    );

    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    $unlocked = app(DecideApprovalStep::class)->execute($unlockReq, $principal, ApprovalActionType::Approved);
    expect($unlocked->status)->toBe(ApprovalRequestStatus::Approved);
    expect($lock->fresh()?->status)->toBe(PeriodLockStatus::Unlocked);

    // Idempotent apply when already unlocked by this request
    app(PeriodUnlockHandler::class)->apply($unlocked->fresh());

    // Escalation with no assignees: sole principal submits, owner step skipped
    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    app(SaveWorkflowVersion::class)->execute(
        actor: $admin,
        requestType: 'test_approval',
        steps: [[
            'name' => 'Only principal',
            'resolver_type' => 'principal_of_branch',
            'mode' => 'any',
        ]],
        branchId: null,
    );

    // Ensure only one principal exists for branch — principal is requester and filtered out
    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    expect(static fn () => app(SubmitApprovalRequest::class)->execute(
        requester: $principal,
        requestType: 'test_approval',
        payload: ['note' => 'No one left'],
        title: 'Empty',
        branchId: $fixture->tenantA['branch1']->id,
    ))->toThrow(DomainRuleViolation::class);

    // Policy past-assignee view when no pending steps
    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    app(SaveWorkflowVersion::class)->execute(
        actor: $admin,
        requestType: 'test_approval',
        steps: [['name' => 'P', 'resolver_type' => 'principal_of_branch', 'mode' => 'any']],
        branchId: null,
    );
    $viewReq = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Past assignee'],
        title: 'PA',
        branchId: $fixture->tenantA['branch1']->id,
    );
    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    $finished = app(DecideApprovalStep::class)->execute($viewReq, $principal, ApprovalActionType::Approved);
    expect(Gate::forUser($principal)->allows('view', $finished->fresh()))->toBeTrue();

    // Delegation coversType skip + duplicate assignee skip
    ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1'], user: $principal);
    app(DelegateApprovals::class)->execute(
        delegator: $principal,
        delegate: $admin,
        startsOn: now()->toImmutable()->startOfDay(),
        endsOn: now()->toImmutable()->addDays(1)->startOfDay(),
        reason: 'Other types only',
        requestTypes: ['other_type'],
    );
    // Also create overlapping type-matching delegation where delegate already principal? use owner
    $owner = ActsAsRole::perform('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);
    app(DelegateApprovals::class)->execute(
        delegator: $principal,
        delegate: $owner,
        startsOn: now()->toImmutable()->startOfDay(),
        endsOn: now()->toImmutable()->addDays(1)->startOfDay(),
        reason: 'Matching',
        requestTypes: ['test_approval'],
    );
    // Pre-create assignee so duplicate skip hits
    ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1'], user: $admin);
    $dup = app(SubmitApprovalRequest::class)->execute(
        requester: $admin,
        requestType: 'test_approval',
        payload: ['note' => 'Dup delegate'],
        title: 'Dup',
        branchId: $fixture->tenantA['branch1']->id,
    );
    $step = $dup->steps->firstWhere('status', ApprovalStepStatus::Pending);
    expect(
        ApprovalStepAssignee::query()
            ->where('approval_request_step_id', $step->id)
            ->where('user_id', $owner->id)
            ->exists()
    )->toBeTrue();

    // Force writeAssignees path with existing delegate by re-activating
    ApprovalStepAssignee::query()->where('approval_request_step_id', $step->id)->delete();
    ApprovalStepAssignee::query()->create([
        'approval_request_step_id' => $step->id,
        'user_id' => $owner->id,
        'status' => ApprovalAssigneeStatus::Pending,
        'via_delegation_id' => null,
    ]);
    app(AssigneeResolver::class)->activateStep($dup->fresh(['steps']), $step->fresh());
});
