<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Events\PermissionsChanged;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\RolePermission;
use Modules\Identity\Services\PermissionCache;

final class UpdateRolePermissions
{
    public function __construct(
        private readonly AuditRecorder $auditRecorder,
        private readonly PermissionCache $permissionCache,
    ) {}

    /**
     * @param  array<int, VisibilityLevel|null>  $permissions  permission_id => visibility, null removes
     */
    public function execute(Role $role, array $permissions, string $reason): Role
    {
        $reason = $this->requireReason($reason);

        return DB::transaction(function () use ($role, $permissions, $reason): Role {
            if ($role->is_locked) {
                throw new DomainRuleViolation(
                    errorCode: 'identity.locked_role',
                    translationKey: 'identity::errors.locked_role',
                );
            }

            $before = $role->rolePermissions()
                ->with('permission')
                ->get()
                ->mapWithKeys(static fn (RolePermission $row): array => [
                    $row->permission_id => $row->visibility?->value,
                ])
                ->all();

            foreach ($permissions as $permissionId => $visibility) {
                $permissionId = (int) $permissionId;

                if ($visibility === null) {
                    RolePermission::query()
                        ->where('role_id', $role->id)
                        ->where('permission_id', $permissionId)
                        ->delete();

                    continue;
                }

                RolePermission::query()->updateOrCreate(
                    [
                        'role_id' => $role->id,
                        'permission_id' => $permissionId,
                    ],
                    [
                        'visibility' => $visibility,
                    ],
                );
            }

            $role->is_customized = true;
            $role->save();

            $role->load('rolePermissions.permission');

            $after = $role->rolePermissions
                ->mapWithKeys(static fn (RolePermission $row): array => [
                    $row->permission_id => $row->visibility?->value,
                ])
                ->all();

            $this->permissionCache->bumpOrgRoleVersion();

            $this->auditRecorder->record(new AuditEntry(
                action: 'identity.role.permissions_updated',
                module: 'identity',
                auditableType: 'role',
                auditableId: (int) $role->id,
                auditableUuid: $role->uuid,
                oldValues: ['permissions' => $before],
                newValues: ['permissions' => $after],
                reason: $reason,
                metadata: [
                    'organization_id' => $role->organization_id,
                ],
            ));

            PermissionsChanged::dispatch(
                $role->organization_id !== null ? (int) $role->organization_id : null,
                null,
                (int) $role->id,
            );

            return $role;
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
