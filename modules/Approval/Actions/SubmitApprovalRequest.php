<?php

declare(strict_types=1);

namespace Modules\Approval\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Modules\Approval\Enums\ApprovalActionType;
use Modules\Approval\Enums\ApprovalRequestStatus;
use Modules\Approval\Enums\ApprovalStepStatus;
use Modules\Approval\Events\ApprovalRequestSubmitted;
use Modules\Approval\Models\ApprovalAction;
use Modules\Approval\Models\ApprovalRequest;
use Modules\Approval\Models\ApprovalRequestStep;
use Modules\Approval\Services\AssigneeResolver;
use Modules\Approval\Services\ApprovalTypeRegistry;
use Modules\Approval\Services\ConditionEvaluator;
use Modules\Approval\Services\WorkflowResolver;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Contracts\Authorization\PermissionChecker;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Data\ScopeRef;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Services\NumberingService;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Models\User;

final class SubmitApprovalRequest
{
    public function __construct(
        private readonly ApprovalTypeRegistry $types,
        private readonly WorkflowResolver $workflows,
        private readonly ConditionEvaluator $conditions,
        private readonly AssigneeResolver $assignees,
        private readonly NumberingService $numbering,
        private readonly PermissionChecker $permissions,
        private readonly ?AuditRecorder $audit = null,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function execute(
        User $requester,
        string $requestType,
        array $payload,
        string $title,
        ?string $description = null,
        ?int $branchId = null,
        ?string $subjectType = null,
        ?int $subjectId = null,
        ?string $subjectVersion = null,
    ): ApprovalRequest {
        $definition = $this->types->get($requestType);

        if (! $this->permissions->can($requester, $definition->submitPermission, $branchId)) {
            throw new DomainRuleViolation(
                errorCode: 'approval.submit_forbidden',
                translationKey: 'approval::errors.submit_forbidden',
            );
        }

        $handler = $this->types->handler($requestType);
        $validator = Validator::make($payload, $handler->rules());
        if ($validator->fails()) {
            throw new DomainRuleViolation(
                errorCode: 'approval.payload_invalid',
                translationKey: 'approval::errors.payload_invalid',
                context: ['errors' => $validator->errors()->first()],
            );
        }

        $validated = $validator->validated();
        $handler->validateSubmission($requester, $validated, $branchId);

        $workflow = $this->workflows->resolve($requestType, $branchId);
        $snapshots = $handler->snapshotTargets($validated, $branchId);
        $validated['_snapshots'] = $snapshots;

        $organizationId = Tenancy::current()->requireOrganization();

        return DB::transaction(function () use (
            $requester,
            $requestType,
            $validated,
            $title,
            $description,
            $branchId,
            $subjectType,
            $subjectId,
            $subjectVersion,
            $workflow,
            $organizationId,
        ): ApprovalRequest {
            $requestNo = $this->numbering->next(
                'approval_request',
                ScopeRef::organization($organizationId),
            );

            /** @var ApprovalRequest $request */
            $request = ApprovalRequest::query()->create([
                'branch_id' => $branchId,
                'request_no' => $requestNo,
                'request_type' => $requestType,
                'approval_workflow_id' => $workflow->id,
                'workflow_version' => $workflow->version,
                'requester_user_id' => $requester->id,
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'subject_version' => $subjectVersion,
                'title' => $title,
                'description' => $description,
                'payload' => $validated,
                'status' => ApprovalRequestStatus::Pending,
                'current_step_order' => null,
                'submitted_at' => now(),
                'created_by' => $requester->id,
                'updated_by' => $requester->id,
            ]);

            $firstActive = null;
            foreach ($workflow->steps as $workflowStep) {
                $passes = $this->conditions->passes($workflowStep->condition, $validated);
                $status = $passes ? ApprovalStepStatus::Pending : ApprovalStepStatus::Skipped;

                /** @var ApprovalRequestStep $requestStep */
                $requestStep = ApprovalRequestStep::query()->create([
                    'approval_request_id' => $request->id,
                    'step_order' => $workflowStep->step_order,
                    'name' => $workflowStep->name,
                    'resolver_type' => $workflowStep->resolver_type,
                    'resolver_config' => $workflowStep->resolver_config,
                    'mode' => $workflowStep->mode,
                    'condition' => $workflowStep->condition,
                    'status' => $status,
                    'created_by' => $requester->id,
                    'updated_by' => $requester->id,
                ]);

                if ($passes && $firstActive === null) {
                    $firstActive = $requestStep;
                }
            }

            if ($firstActive === null) {
                throw new DomainRuleViolation(
                    errorCode: 'approval.no_applicable_steps',
                    translationKey: 'approval::errors.no_applicable_steps',
                );
            }

            // Mark non-first pending steps as waiting (still Pending until activated)
            foreach ($request->steps()->where('status', ApprovalStepStatus::Pending->value)->get() as $pendingStep) {
                if ((int) $pendingStep->id === (int) $firstActive->id) {
                    continue;
                }
                // Leave as Pending but without assignees — only current step has assignees
            }

            $this->assignees->activateStep($request->fresh(['steps']) ?? $request, $firstActive->fresh() ?? $firstActive);

            ApprovalAction::query()->create([
                'approval_request_id' => $request->id,
                'approval_request_step_id' => null,
                'user_id' => $requester->id,
                'on_behalf_of_user_id' => null,
                'action' => ApprovalActionType::Submitted,
                'comment' => null,
                'created_by' => $requester->id,
                'updated_by' => $requester->id,
            ]);

            $this->recordAudit('approval.request.submitted', $request, $requester->id);

            $request = $request->fresh(['steps.assignees', 'actions']) ?? $request;
            event(new ApprovalRequestSubmitted($request));

            return $request;
        });
    }

    private function recordAudit(string $action, ApprovalRequest $request, int $userId): void
    {
        $recorder = $this->audit ?? (app()->bound(AuditRecorder::class) ? app(AuditRecorder::class) : null);
        if ($recorder === null) {
            return;
        }

        $recorder->record(new AuditEntry(
            action: $action,
            module: 'approval',
            auditableType: 'approval_request',
            auditableId: (int) $request->id,
            auditableUuid: $request->uuid,
            newValues: [
                'request_type' => $request->request_type,
                'status' => $request->status->value,
                'request_no' => $request->request_no,
            ],
            metadata: [
                'user_id' => $userId,
                'branch_id' => $request->branch_id,
            ],
        ));
    }
}
