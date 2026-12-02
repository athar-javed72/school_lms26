<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Events\PermissionsChanged;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\RolePermission;
use Modules\Identity\Models\UserRoleAssignment;
use Modules\Identity\Services\PermissionCache;

final class DeleteRole
{
    public function __construct(
        private readonly AuditRecorder $auditRecorder,
        private readonly PermissionCache $permissionCache,
    ) {}

    public function execute(Role $role, ?string $reason = null): void
    {
        DB::transaction(function () use ($role, $reason): void {
            if ($role->is_locked) {
                throw new DomainRuleViolation(
                    errorCode: 'identity.locked_role',
                    translationKey: 'identity::errors.locked_role',
                );
            }

            $today = CarbonImmutable::today();

            $hasActiveAssignments = UserRoleAssignment::query()
                ->where('role_id', $role->id)
                ->get()
                ->contains(static fn (UserRoleAssignment $assignment): bool => $assignment->isActiveOn($today));

            if ($hasActiveAssignments) {
                throw new DomainRuleViolation(
                    errorCode: 'identity.role_has_assignments',
                    translationKey: 'identity::errors.role_has_assignments',
                );
            }

            $oldValues = [
                'slug' => $role->slug,
                'name' => $role->name,
            ];

            $organizationId = $role->organization_id !== null ? (int) $role->organization_id : null;
            $roleId = (int) $role->id;
            $roleUuid = $role->uuid;

            RolePermission::query()->where('role_id', $role->id)->delete();
            $role->delete();

            if ($organizationId !== null) {
                $this->permissionCache->bumpOrgRoleVersion();
            }

            $this->auditRecorder->record(new AuditEntry(
                action: 'identity.role.deleted',
                module: 'identity',
                auditableType: 'role',
                auditableId: $roleId,
                auditableUuid: $roleUuid,
                oldValues: $oldValues,
                newValues: null,
                reason: $reason,
                metadata: [
                    'organization_id' => $organizationId,
                ],
            ));

            PermissionsChanged::dispatch($organizationId, null, $roleId);
        });
    }
}
