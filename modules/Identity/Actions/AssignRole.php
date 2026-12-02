<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Core\Support\Authorization\SeparationOfDuties;
use Modules\Identity\Events\PermissionsChanged;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserRoleAssignment;
use Modules\Identity\Services\PermissionCache;
use Modules\Identity\Services\SubsetRuleChecker;

final class AssignRole
{
    public function __construct(
        private readonly AuditRecorder $auditRecorder,
        private readonly SeparationOfDuties $separationOfDuties,
        private readonly SubsetRuleChecker $subsetRuleChecker,
        private readonly PermissionCache $permissionCache,
    ) {}

    public function execute(
        User $actor,
        User $target,
        Role $role,
        ScopeType $scopeType,
        ?int $scopeId,
        ?VisibilityLevel $visibility,
        CarbonImmutable $startsOn,
        ?CarbonImmutable $endsOn = null,
        ?string $reason = null,
    ): UserRoleAssignment {
        return DB::transaction(function () use (
            $actor,
            $target,
            $role,
            $scopeType,
            $scopeId,
            $visibility,
            $startsOn,
            $endsOn,
            $reason,
        ): UserRoleAssignment {
            $this->separationOfDuties->assert('SOD-07', $actor, [
                'target_user_id' => $target->id,
            ]);

            $organizationId = (int) $target->organization_id;

            $this->subsetRuleChecker->assertCanAssignRole(
                $actor,
                $role,
                $scopeType,
                $scopeId,
                $visibility,
                $startsOn,
                $endsOn,
            );

            $this->subsetRuleChecker->assertNoOverlappingAssignment(
                $organizationId,
                (int) $target->id,
                (int) $role->id,
                $scopeType,
                $scopeId,
                $startsOn,
                $endsOn,
            );

            $assignment = UserRoleAssignment::query()->create([
                'organization_id' => $organizationId,
                'user_id' => $target->id,
                'role_id' => $role->id,
                'scope_type' => $scopeType,
                'scope_id' => $scopeId,
                'visibility' => $visibility,
                'starts_on' => $startsOn->toDateString(),
                'ends_on' => $endsOn?->toDateString(),
                'assigned_by' => $actor->id,
                'reason' => $reason,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $this->permissionCache->bumpUserVersion((int) $target->id);

            $this->auditRecorder->record(new AuditEntry(
                action: 'identity.role_assignment.assigned',
                module: 'identity',
                auditableType: 'user_role_assignment',
                auditableId: (int) $assignment->id,
                auditableUuid: $assignment->uuid,
                oldValues: null,
                newValues: [
                    'user_id' => $target->id,
                    'role_id' => $role->id,
                    'role_slug' => $role->slug,
                    'scope_type' => $scopeType->value,
                    'scope_id' => $scopeId,
                    'visibility' => $visibility?->value,
                    'starts_on' => $startsOn->toDateString(),
                    'ends_on' => $endsOn?->toDateString(),
                ],
                reason: $reason,
                metadata: [
                    'organization_id' => $organizationId,
                    'target_user_id' => $target->id,
                ],
            ));

            PermissionsChanged::dispatch($organizationId, (int) $target->id, (int) $role->id);

            return $assignment;
        });
    }
}