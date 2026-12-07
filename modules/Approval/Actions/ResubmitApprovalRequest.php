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
use Modules\Approval\Models\ApprovalStepAssignee;
use Modules\Approval\Services\ApprovalTypeRegistry;
use Modules\Approval\Services\AssigneeResolver;
use Modules\Approval\Services\ConditionEvaluator;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Models\User;

final class ResubmitApprovalRequest
{
    public function __construct(
        private readonly ApprovalTypeRegistry $types,
        private readonly ConditionEvaluator $conditions,
        private readonly AssigneeResolver $assignees,
        private readonly ?AuditRecorder $audit = null,
    ) {}

    /**
     * @param  array<string, mixed>|null  $payload
     */
    public function execute(ApprovalRequest $request, User $actor, ?array $payload = null): ApprovalRequest
    {
        if ($request->status !== ApprovalRequestStatus::Returned) {
            throw new DomainRuleViolation(
                errorCode: 'approval.not_returned',
                translationKey: 'approval::errors.not_returned',
            );
        }

        if ((int) $actor->id !== (int) $request->requester_user_id) {
            throw new DomainRuleViolation(
                errorCode: 'approval.resubmit_forbidden',
                translationKey: 'approval::errors.resubmit_forbidden',
            );
        }

        $handler = $this->types->handler($request->request_type);
        $newPayload = $payload ?? $request->payload;
        unset($newPayload['_snapshots']);

        $validator = Validator::make($newPayload, $handler->rules());
        if ($validator->fails()) {
            throw new DomainRuleViolation(
                errorCode: 'approval.payload_invalid',
                translationKey: 'approval::errors.payload_invalid',
                context: ['errors' => $validator->errors()->first()],
            );
        }

        $validated = $validator->validated();
        $handler->validateSubmission($actor, $validated, $request->branch_id);
        $validated['_snapshots'] = $handler->snapshotTargets($validated, $request->branch_id);

        return DB::transaction(function () use ($request, $actor, $validated): ApprovalRequest {
            /** @var ApprovalRequest $locked */
            $locked = ApprovalRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            // Detach action FKs, then clear old steps (RESTRICT prevents delete while referenced)
            ApprovalAction::query()
                ->where('approval_request_id', $locked->id)
                ->update(['approval_request_step_id' => null]);

            $stepIds = $locked->steps()->pluck('id')->all();
            if ($stepIds !== []) {
                ApprovalStepAssignee::query()
                    ->whereIn('approval_request_step_id', $stepIds)
                    ->delete();
                ApprovalRequestStep::query()->whereIn('id', $stepIds)->delete();
            }

            $locked->load('workflow.steps');
            $workflow = $locked->workflow;
            if ($workflow === null) {
                throw new DomainRuleViolation(
                    errorCode: 'approval.workflow_missing',
                    translationKey: 'approval::errors.workflow_missing',
                );
            }

            $firstActive = null;
            foreach ($workflow->steps as $workflowStep) {
                $passes = $this->conditions->passes($workflowStep->condition, $validated);
                $status = $passes ? ApprovalStepStatus::Pending : ApprovalStepStatus::Skipped;

                $requestStep = ApprovalRequestStep::query()->create([
                    'approval_request_id' => $locked->id,
                    'step_order' => $workflowStep->step_order,
                    'name' => $workflowStep->name,
                    'resolver_type' => $workflowStep->resolver_type,
                    'resolver_config' => $workflowStep->resolver_config,
                    'mode' => $workflowStep->mode,
                    'condition' => $workflowStep->condition,
                    'status' => $status,
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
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

            $locked->payload = $validated;
            $locked->status = ApprovalRequestStatus::Pending;
            $locked->decided_at = null;
            $locked->apply_error = null;
            $locked->submitted_at = now()->toImmutable();
            $locked->updated_by = $actor->id;
            $locked->save();

            $this->assignees->activateStep($locked->fresh(['steps']) ?? $locked, $firstActive);

            ApprovalAction::query()->create([
                'approval_request_id' => $locked->id,
                'user_id' => $actor->id,
                'action' => ApprovalActionType::Resubmitted,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $recorder = $this->audit ?? (app()->bound(AuditRecorder::class) ? app(AuditRecorder::class) : null);
            $recorder?->record(new AuditEntry(
                action: 'approval.request.submitted',
                module: 'approval',
                auditableType: 'approval_request',
                auditableId: (int) $locked->id,
                auditableUuid: $locked->uuid,
                newValues: ['status' => ApprovalRequestStatus::Pending->value, 'resubmitted' => true],
                metadata: ['user_id' => (int) $actor->id],
            ));

            $fresh = $locked->fresh(['steps.assignees', 'actions']) ?? $locked;
            event(new ApprovalRequestSubmitted($fresh));

            return $fresh;
        });
    }
}
