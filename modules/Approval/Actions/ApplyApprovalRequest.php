<?php

declare(strict_types=1);

namespace Modules\Approval\Actions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Modules\Approval\Enums\ApprovalActionType;
use Modules\Approval\Enums\ApprovalRequestStatus;
use Modules\Approval\Events\ApprovalRequestApplyFailed;
use Modules\Approval\Events\ApprovalRequestApproved;
use Modules\Approval\Models\ApprovalAction;
use Modules\Approval\Models\ApprovalRequest;
use Modules\Approval\Services\ApprovalTypeRegistry;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Models\User;
use Throwable;

final class ApplyApprovalRequest
{
    public function __construct(
        private readonly ApprovalTypeRegistry $types,
        private readonly ?AuditRecorder $audit = null,
    ) {}

    public function execute(ApprovalRequest $request): ApprovalRequest
    {
        if ($request->status === ApprovalRequestStatus::Approved && $request->applied_at !== null) {
            return $request;
        }

        $handler = $this->types->handler($request->request_type);
        /** @var User $requester */
        $requester = User::query()->findOrFail($request->requester_user_id);

        try {
            return DB::transaction(function () use ($request, $handler, $requester): ApprovalRequest {
                /** @var ApprovalRequest $locked */
                $locked = ApprovalRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

                if ($locked->status === ApprovalRequestStatus::Approved && $locked->applied_at !== null) {
                    return $locked;
                }

                $handler->validateSubmission($requester, $locked->payload, $locked->branch_id);
                $this->assertSnapshots($locked, $handler->harmlessChanges());

                $handler->apply($locked);

                $locked->status = ApprovalRequestStatus::Approved;
                $locked->applied_at = now()->toImmutable();
                $locked->decided_at = $locked->decided_at ?? now()->toImmutable();
                $locked->apply_error = null;
                $locked->save();

                ApprovalAction::query()->create([
                    'approval_request_id' => $locked->id,
                    'approval_request_step_id' => null,
                    'user_id' => $requester->id,
                    'action' => ApprovalActionType::Applied,
                    'comment' => null,
                    'created_by' => $requester->id,
                    'updated_by' => $requester->id,
                ]);

                $this->recordAudit('approval.request.applied', $locked, (int) $requester->id);
                event(new ApprovalRequestApproved($locked));

                return $locked->fresh() ?? $locked;
            });
        } catch (Throwable $e) {
            $message = $e instanceof DomainRuleViolation
                ? $e->translatedMessage()
                : $e->getMessage();

            $request->status = ApprovalRequestStatus::ApplyFailed;
            $request->apply_error = $message;
            $request->decided_at = now()->toImmutable();
            $request->save();

            ApprovalAction::query()->create([
                'approval_request_id' => $request->id,
                'approval_request_step_id' => null,
                'user_id' => $requester->id,
                'action' => ApprovalActionType::ApplyFailed,
                'comment' => $message,
                'created_by' => $requester->id,
                'updated_by' => $requester->id,
            ]);

            $this->recordAudit('approval.request.apply_failed', $request, (int) $requester->id, $message);
            event(new ApprovalRequestApplyFailed($request->fresh() ?? $request));

            return $request->fresh() ?? $request;
        }
    }

    /**
     * @param  list<string>  $harmless
     */
    private function assertSnapshots(ApprovalRequest $request, array $harmless): void
    {
        $snapshots = $request->payload['_snapshots'] ?? [];
        if (! is_array($snapshots)) {
            return;
        }

        foreach ($snapshots as $snapshot) {
            if (! is_array($snapshot)) {
                continue;
            }

            $type = (string) ($snapshot['type'] ?? '');
            $id = (int) ($snapshot['id'] ?? 0);
            $version = (string) ($snapshot['version'] ?? '');

            if ($type === '' || $id === 0) {
                continue;
            }

            if (in_array($type, $harmless, true)) {
                continue;
            }

            $modelClass = Relation::getMorphedModel($type);
            if ($modelClass === null || ! is_subclass_of($modelClass, Model::class)) {
                throw new DomainRuleViolation(
                    errorCode: 'approval.snapshot_type_unknown',
                    translationKey: 'approval::errors.snapshot_changed',
                    context: ['type' => $type],
                );
            }

            /** @var Model|null $target */
            $target = $modelClass::query()->whereKey($id)->first();
            if ($target === null) {
                throw new DomainRuleViolation(
                    errorCode: 'approval.snapshot_missing',
                    translationKey: 'approval::errors.snapshot_changed',
                    context: ['type' => $type],
                );
            }

            $current = $target->getAttribute('updated_at');
            $currentVersion = $current instanceof \DateTimeInterface
                ? $current->format('Y-m-d H:i:s.u')
                : (string) $current;

            if ($currentVersion !== $version) {
                // Also accept format without microseconds
                $alt = $current instanceof \DateTimeInterface
                    ? $current->format('Y-m-d H:i:s')
                    : $currentVersion;
                if ($alt !== $version && $currentVersion !== $version) {
                    throw new DomainRuleViolation(
                        errorCode: 'approval.snapshot_changed',
                        translationKey: 'approval::errors.snapshot_changed',
                        context: ['type' => $type],
                    );
                }
            }
        }
    }

    private function recordAudit(string $action, ApprovalRequest $request, int $userId, ?string $reason = null): void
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
            reason: $reason,
            newValues: [
                'status' => $request->status->value,
                'apply_error' => $request->apply_error,
            ],
            metadata: ['user_id' => $userId],
        ));
    }
}
