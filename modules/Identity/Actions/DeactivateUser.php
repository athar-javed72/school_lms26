<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Identity\Queries\SessionAdminRepository;
use Modules\Identity\Services\SubsetRuleChecker;

final class DeactivateUser
{
    public function __construct(
        private readonly AuditRecorder $auditRecorder,
        private readonly SubsetRuleChecker $subsetRuleChecker,
        private readonly SessionAdminRepository $sessionAdminRepository,
    ) {}

    public function execute(User $target, string $reason): User
    {
        $reason = $this->requireReason($reason);

        return DB::transaction(function () use ($target, $reason): User {
            if ($target->status === UserStatus::Inactive) {
                throw new DomainRuleViolation(
                    errorCode: 'identity.user_inactive',
                    translationKey: 'identity::errors.user_inactive',
                );
            }

            $this->subsetRuleChecker->assertNotLastOrgOwner($target);

            $oldValues = [
                'status' => $target->status->value,
                'deactivated_at' => $target->deactivated_at?->format('Y-m-d H:i:s'),
            ];

            User::withoutAuditing(function () use ($target): void {
                $target->status = UserStatus::Inactive;
                $target->deactivated_at = CarbonImmutable::now();
                $target->save();
            });

            $this->sessionAdminRepository->deleteSessionsForUser((int) $target->id);

            $this->auditRecorder->record(new AuditEntry(
                action: 'identity.user.deactivated',
                module: 'identity',
                auditableType: 'user',
                auditableId: (int) $target->id,
                auditableUuid: $target->uuid,
                oldValues: $oldValues,
                newValues: [
                    'status' => UserStatus::Inactive->value,
                    'deactivated_at' => $target->deactivated_at?->format('Y-m-d H:i:s'),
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
