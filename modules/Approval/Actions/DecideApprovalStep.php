<?php

declare(strict_types=1);

namespace Modules\Approval\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Approval\Enums\ApprovalActionType;
use Modules\Approval\Enums\ApprovalAssigneeStatus;
use Modules\Approval\Enums\ApprovalRequestStatus;
use Modules\Approval\Enums\ApprovalStepMode;
use Modules\Approval\Enums\ApprovalStepStatus;
use Modules\Approval\Events\ApprovalRequestRejected;
use Modules\Approval\Events\ApprovalRequestReturned;
use Modules\Approval\Events\ApprovalStepDecided;
use Modules\Approval\Models\ApprovalAction;
use Modules\Approval\Models\ApprovalRequest;
use Modules\Approval\Models\ApprovalRequestStep;
use Modules\Approval\Models\ApprovalStepAssignee;
use Modules\Approval\Services\AssigneeResolver;
use Modules\Approval\Services\ApprovalTypeRegistry;
use Modules\Approval\Services\DelegationLookup;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Contracts\Authorization\PermissionChecker;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Services\ImpersonationGuard;
use Modules\Identity\Models\User;

final class DecideApprovalStep
{
    public function __construct(
        private readonly ApprovalTypeRegistry $types,
        private readonly PermissionChecker $permissions,
        private readonly DelegationLookup $delegations,
        private readonly AssigneeResolver $assignees,
        private readonly ApplyApprovalRequest $apply,
        private readonly ImpersonationGuard $impersonation,
        private readonly ?AuditRecorder $audit = null,
    ) {}

    public function execute(
        ApprovalRequest $request,
        User $actor,
        ApprovalActionType $decision,
        ?string $comment = null,
    ): ApprovalRequest {
        if (! in_array($decision, [ApprovalActionType::Approved, ApprovalActionType::Rejected, ApprovalActionType::Returned], true)) {
            throw new DomainRuleViolation(
                errorCode: 'approval.invalid_decision',
                translationKey: 'approval::errors.invalid_decision',
            );
        }

        if ($request->status !== ApprovalRequestStatus::Pending) {
            throw new DomainRuleViolation(
                errorCode: 'approval.not_pending',
                translationKey: 'approval::errors.not_pending',
            );
        }

        if (in_array($decision, [ApprovalActionType::Rejected, ApprovalActionType::Returned], true)
            && ($comment === null || trim($comment) === '')
        ) {
            throw new DomainRuleViolation(
                errorCode: 'approval.comment_required',
                translationKey: 'approval::errors.comment_required',
            );
        }

        $definition = $this->types->get($request->request_type);
        $handler = $this->types->handler($request->request_type);

        if ($handler->isMoneyType()) {
            $this->impersonation->assertCanApproveMoney();
        }

        $permission = $decision === ApprovalActionType::Approved
            ? $definition->approvePermission
            : $definition->rejectPermission;

        if (! $this->permissions->can($actor, $permission, $request->branch_id)) {
            throw new DomainRuleViolation(
                errorCode: 'approval.decide_forbidden',
                translationKey: 'approval::errors.decide_forbidden',
            );
        }

        $blocked = $this->assignees->isBlockedBySod($actor, $request);
        if ($blocked !== null) {
            throw new DomainRuleViolation(
                errorCode: 'approval.sod_blocked',
                translationKey: 'approval::errors.sod_blocked',
                context: ['rule_id' => $blocked],
            );
        }

        /** @var ApprovalRequestStep|null $step */
        $step = $request->steps()
            ->where('step_order', $request->current_step_order)
            ->where('status', ApprovalStepStatus::Pending->value)
            ->first();

        if ($step === null) {
            throw new DomainRuleViolation(
                errorCode: 'approval.no_active_step',
                translationKey: 'approval::errors.no_active_step',
            );
        }

        [$assignee, $onBehalfOf] = $this->resolveAssigneeContext($step, $actor, $request->request_type);

        return DB::transaction(function () use ($request, $actor, $decision, $comment, $step, $assignee, $onBehalfOf, $handler): ApprovalRequest {
            /** @var ApprovalRequest $locked */
            $locked = ApprovalRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            ApprovalAction::query()->create([
                'approval_request_id' => $locked->id,
                'approval_request_step_id' => $step->id,
                'user_id' => $actor->id,
                'on_behalf_of_user_id' => $onBehalfOf,
                'action' => $decision,
                'comment' => $comment,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $assignee->status = ApprovalAssigneeStatus::Acted;
            $assignee->save();

            $auditAction = match ($decision) {
                ApprovalActionType::Approved => 'approval.request.approved',
                ApprovalActionType::Rejected => 'approval.request.rejected',
                ApprovalActionType::Returned => 'approval.request.returned',
                default => 'approval.request.approved',
            };

            if ($decision === ApprovalActionType::Rejected) {
                $step->status = ApprovalStepStatus::Rejected;
                $step->decided_at = now()->toImmutable();
                $step->save();

                $locked->status = ApprovalRequestStatus::Rejected;
                $locked->decided_at = now()->toImmutable();
                $locked->save();

                $handler->onRejected($locked);
                $this->recordAudit($auditAction, $locked, (int) $actor->id, $comment, $onBehalfOf);
                event(new ApprovalStepDecided($locked, $step, $decision, (int) $actor->id));
                event(new ApprovalRequestRejected($locked));

                return $locked->fresh(['steps.assignees', 'actions']) ?? $locked;
            }

            if ($decision === ApprovalActionType::Returned) {
                $step->status = ApprovalStepStatus::Returned;
                $step->decided_at = now()->toImmutable();
                $step->save();

                $locked->status = ApprovalRequestStatus::Returned;
                $locked->decided_at = now()->toImmutable();
                $locked->current_step_order = null;
                $locked->save();

                $handler->onReturned($locked);
                $this->recordAudit($auditAction, $locked, (int) $actor->id, $comment, $onBehalfOf);
                event(new ApprovalStepDecided($locked, $step, $decision, (int) $actor->id));
                event(new ApprovalRequestReturned($locked));

                return $locked->fresh(['steps.assignees', 'actions']) ?? $locked;
            }

            // Approved
            $stepComplete = $this->stepIsComplete($step);

            if (! $stepComplete) {
                $this->recordAudit($auditAction, $locked, (int) $actor->id, $comment, $onBehalfOf);
                event(new ApprovalStepDecided($locked, $step, $decision, (int) $actor->id));

                return $locked->fresh(['steps.assignees', 'actions']) ?? $locked;
            }

            $step->status = ApprovalStepStatus::Approved;
            $step->decided_at = now()->toImmutable();
            $step->save();

            // Supersede remaining pending assignees in any-mode
            if ($step->mode === ApprovalStepMode::Any) {
                ApprovalStepAssignee::query()
                    ->where('approval_request_step_id', $step->id)
                    ->where('status', ApprovalAssigneeStatus::Pending->value)
                    ->update(['status' => ApprovalAssigneeStatus::Superseded->value]);
            }

            $next = $locked->steps()
                ->where('step_order', '>', $step->step_order)
                ->whereNotIn('status', [ApprovalStepStatus::Skipped->value, ApprovalStepStatus::Escalated->value])
                ->orderBy('step_order')
                ->first();

            $this->recordAudit($auditAction, $locked, (int) $actor->id, $comment, $onBehalfOf);
            event(new ApprovalStepDecided($locked, $step, $decision, (int) $actor->id));

            if ($next instanceof ApprovalRequestStep) {
                $this->assignees->activateStep($locked, $next);

                return $locked->fresh(['steps.assignees', 'actions']) ?? $locked;
            }

            // Final step — apply
            return $this->apply->execute($locked);
        });
    }

    /**
     * @return array{0: ApprovalStepAssignee, 1: int|null}
     */
    private function resolveAssigneeContext(ApprovalRequestStep $step, User $actor, string $requestType): array
    {
        $actorId = (int) $actor->id;

        /** @var ApprovalStepAssignee|null $direct */
        $direct = $step->assignees()
            ->where('user_id', $actorId)
            ->where('status', ApprovalAssigneeStatus::Pending->value)
            ->first();

        if ($direct !== null) {
            $onBehalf = $direct->via_delegation_id !== null
                ? (int) ($direct->delegation?->delegator_user_id ?? 0) ?: null
                : null;

            if ($direct->via_delegation_id !== null && $onBehalf === null) {
                $direct->load('delegation');
                $onBehalf = $direct->delegation !== null ? (int) $direct->delegation->delegator_user_id : null;
            }

            return [$direct, $onBehalf];
        }

        // Actor may be a delegate for a pending assignee even if not listed
        $actingFor = $this->delegations->actingForUserIds($actorId, $requestType);
        /** @var ApprovalStepAssignee|null $via */
        $via = $step->assignees()
            ->whereIn('user_id', $actingFor)
            ->where('status', ApprovalAssigneeStatus::Pending->value)
            ->first();

        if ($via === null) {
            throw new DomainRuleViolation(
                errorCode: 'approval.not_assignee',
                translationKey: 'approval::errors.not_assignee',
            );
        }

        $delegation = $this->delegations->activeBetween((int) $via->user_id, $actorId, $requestType);
        if ($delegation === null && (int) $via->user_id !== $actorId) {
            throw new DomainRuleViolation(
                errorCode: 'approval.not_assignee',
                translationKey: 'approval::errors.not_assignee',
            );
        }

        return [$via, (int) $via->user_id !== $actorId ? (int) $via->user_id : null];
    }

    private function stepIsComplete(ApprovalRequestStep $step): bool
    {
        if ($step->mode === ApprovalStepMode::Any) {
            return true;
        }

        $pending = $step->assignees()
            ->where('status', ApprovalAssigneeStatus::Pending->value)
            ->whereNull('via_delegation_id')
            ->count();

        return $pending === 0;
    }

    private function recordAudit(
        string $action,
        ApprovalRequest $request,
        int $userId,
        ?string $comment,
        ?int $onBehalfOf,
    ): void {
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
            reason: $comment,
            newValues: [
                'status' => $request->status->value,
                'on_behalf_of_user_id' => $onBehalfOf,
            ],
            metadata: ['user_id' => $userId],
        ));
    }
}
