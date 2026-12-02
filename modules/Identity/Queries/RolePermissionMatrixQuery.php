<?php

declare(strict_types=1);

namespace Modules\Identity\Queries;

use Modules\Identity\Models\Permission;
use Modules\Identity\Models\Role;
use Modules\Identity\Support\PermissionRegistry;

final class RolePermissionMatrixQuery
{
    /**
     * @return array{
     *     modules: array<string, array{resources: array<string, array{label: string, cells: array<string, array<string, mixed>>}>}>,
     *     actions: list<string>,
     *     users_affected: int
     * }
     */
    public function forRole(Role $role): array
    {
        $permissions = Permission::query()
            ->where('is_deprecated', false)
            ->orderBy('module')
            ->orderBy('resource')
            ->orderBy('action')
            ->get();

        $granted = $role->rolePermissions()
            ->with('permission')
            ->get()
            ->keyBy('permission_id');

        $actions = PermissionRegistry::ALLOWED_ACTIONS;

        $grouped = [];

        foreach ($permissions as $permission) {
            $module = strtoupper($permission->module);
            $resource = $permission->resource;

            if (! isset($grouped[$module]['resources'][$resource])) {
                $grouped[$module]['resources'][$resource] = [
                    'label' => $permission->resource,
                    'cells' => [],
                ];
            }

            $row = &$grouped[$module]['resources'][$resource];
            $assignment = $granted->get($permission->id);

            $row['cells'][$permission->action] = [
                'permission_id' => $permission->id,
                'key' => $permission->key,
                'granted' => $assignment !== null,
                'visibility' => ($assignment !== null && $assignment->visibility !== null)
                    ? $assignment->visibility->value
                    : $role->default_visibility->value,
                'is_sensitive' => $permission->is_sensitive,
                'org_scope_only' => $permission->org_scope_only,
                'label' => $permission->localizedLabel(),
            ];

            unset($row);
        }

        return [
            'modules' => $grouped,
            'actions' => $actions,
            'users_affected' => $role->userAssignments()->whereNull('ends_on')->distinct('user_id')->count('user_id'),
        ];
    }
}
