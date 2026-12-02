<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;

final class UnlockUser
{
    public function __construct(
        private readonly AuditRecorder $auditRecorder,
    ) {}

    public function execute(User $target, string $reason): User
    {
        $reason = $this->requireReason($reason);

        return DB::transaction(function () use ($target, $reason): User {
            $oldValues = [
                'status' => $target->status->value,
                'locked_until' => $target->locked_until?->format('Y-m-d H:i:s'),
                'failed_login_count' => $target->failed_login_count,
            ];

            User::withoutAuditing(function () use ($target): void {
                $target->status = UserStatus::Active;
                $target->locked_until = null;
                $target->failed_login_count = 0;
                $target->save();
            });

            $this->auditRecorder->record(new AuditEntry(
                action: 'identity.user.unlocked',
                module: 'identity',
                auditableType: 'user',
                auditableId: (int) $target->id,
                auditableUuid: $target->uuid,
                oldValues: $oldValues,
                newValues: [
                    'status' => UserStatus::Active->value,
                    'locked_until' => null,
                    'failed_login_count' => 0,
                ],
                reason: $reason,
                metadata: [
                    'organization_id' => $target->organization_id,
                ],
            ));

            return $target->fresh() ?? $target;
        });
    }

    private function requireReason(string $reason): string
    {
        $trimmed = trim($reason);
        if (mb_strlen($trimmed) < 10) {
            throw new DomainRuleViolation(
                errorCode: 'identity.reason_required',
                translationKey: 'identity::errors.reason_required',
            );
        }

        return $trimmed;
    }
}
