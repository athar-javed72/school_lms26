<?php

declare(strict_types=1);

namespace Modules\Approval\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Approval\Enums\ApprovalActionType;
use Modules\Approval\Enums\ApprovalRequestStatus;
use Modules\Approval\Events\ApprovalRequestWithdrawn;
use Modules\Approval\Models\ApprovalAction;
use Modules\Approval\Models\ApprovalRequest;
use Modules\Approval\Services\ApprovalTypeRegistry;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Models\User;

final class WithdrawApprovalRequest
{
    public function __construct(
        private readonly ApprovalTypeRegistry $types,
        private readonly ?AuditRecorder $audit = null,
    ) {}

    public function execute(ApprovalRequest $request, User $actor): ApprovalRequest
    {
        if (! $request->status->canWithdraw()) {
            throw new DomainRuleViolation(
                errorCode: 'approval.cannot_withdraw',
                translationKey: 'approval::errors.cannot_withdraw',
            );
        }

        if ((int) $actor->id !== (int) $request->requester_user_id) {
            throw new DomainRuleViolation(
                errorCode: 'approval.withdraw_forbidden',
                translationKey: 'approval::errors.withdraw_forbidden',
            );
        }

        return DB::transaction(function () use ($request, $actor): ApprovalRequest {
            /** @var ApprovalRequest $locked */
            $locked = ApprovalRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            $locked->status = ApprovalRequestStatus::Withdrawn;
            $locked->withdrawn_at = now()->toImmutable();
            $locked->decided_at = now()->toImmutable();
            $locked->updated_by = $actor->id;
            $locked->save();

            ApprovalAction::query()->create([
                'approval_request_id' => $locked->id,
                'user_id' => $actor->id,
                'action' => ApprovalActionType::Withdrawn,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $handler = $this->types->handler($locked->request_type);
            $handler->onWithdrawn($locked);

            $recorder = $this->audit ?? (app()->bound(AuditRecorder::class) ? app(AuditRecorder::class) : null);
            $recorder?->record(new AuditEntry(
                action: 'approval.request.withdrawn',
                module: 'approval',
                auditableType: 'approval_request',
                auditableId: (int) $locked->id,
                auditableUuid: $locked->uuid,
                newValues: ['status' => ApprovalRequestStatus::Withdrawn->value],
                metadata: ['user_id' => (int) $actor->id],
            ));

            $fresh = $locked->fresh() ?? $locked;
            event(new ApprovalRequestWithdrawn($fresh));

            return $fresh;
        });
    }
}
