<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Events\PermissionsChanged;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserRoleAssignment;
use Modules\Identity\Services\PermissionCache;
use Modules\Identity\Services\SubsetRuleChecker;

final class RevokeRole
{
    public function __construct(
        private readonly AuditRecorder $auditRecorder,
        private readonly SubsetRuleChecker $subsetRuleChecker,
        private readonly PermissionCache $permissionCache,
    ) {}

    public function execute(User $target, UserRoleAssignment $assignment, string $reason, bool $useYesterday = false): UserRoleAssignment
    {
        $reason = $this->requireReason($reason);

        return DB::transaction(function () use ($target, $assignment, $reason, $useYesterday): UserRoleAssignment {
            if ((int) $assignment->user_id !== (int) $target->id) {
                throw new DomainRuleViolation(
                    errorCode: 'identity.invalid_scope',
                    translationKey: 'identity::errors.invalid_scope',
                );
            }

            $assignment->loadMissing('role');
            $this->subsetRuleChecker->assertNotLastOrgOwner($target, $assignment);

            $endDate = $useYesterday
                ? CarbonImmutable::today()->subDay()
                : CarbonImmutable::today();

            $oldValues = [
                'ends_on' => $assignment->ends_on?->toDateString(),
            ];

            $assignment->ends_on = $endDate;
            $assignment->save();

            $this->permissionCache->bumpUserVersion((int) $target->id);

            $this->auditRecorder->record(new AuditEntry(
                action: 'identity.role_assignment.revoked',
                module: 'identity',
                auditableType: 'user_role_assignment',
                auditableId: (int) $assignment->id,
                auditableUuid: $assignment->uuid,
                oldValues: $oldValues,
                newValues: [
                    'ends_on' => $endDate->toDateString(),
                ],
                reason: $reason,
                metadata: [
                    'organization_id' => $assignment->organization_id,
                    'target_user_id' => $target->id,
                    'role_slug' => $assignment->role?->slug,
                ],
            ));

            PermissionsChanged::dispatch(
                (int) $assignment->organization_id,
                (int) $target->id,
                (int) $assignment->role_id,
            );

            return $assignment->fresh() ?? $assignment;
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
