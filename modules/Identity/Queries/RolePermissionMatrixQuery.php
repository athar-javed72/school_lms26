<?php

declare(strict_types=1);

namespace Modules\Identity\Queries;

use Modules\Identity\Models\Permission;
use Modules\Identity\Models\Role;
use Modules\Identity\Support\PermissionCatalogLabels;
use Modules\Identity\Support\PermissionRegistry;

final class RolePermissionMatrixQuery
{
    /**
     * @return array{
     *     modules: array<string, array{
     *         key: string,
     *         label: string,
     *         actions: list<string>,
     *         resources: array<string, array{key: string, label: string, cells: array<string, array<string, mixed>>}>
     *     }>,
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

        $actionOrder = array_flip(PermissionRegistry::ALLOWED_ACTIONS);
        $grouped = [];

        foreach ($permissions as $permission) {
            $module = $permission->module;
            $resource = $permission->resource;

            if (! isset($grouped[$module])) {
                $grouped[$module] = [
                    'key' => $module,
                    'label' => PermissionCatalogLabels::module($module),
                    'actions' => [],
                    'resources' => [],
                ];
            }

            if (! isset($grouped[$module]['resources'][$resource])) {
                $grouped[$module]['resources'][$resource] = [
                    'key' => $resource,
                    'label' => PermissionCatalogLabels::resource($module, $resource),
                    'cells' => [],
                ];
            }

            $row = &$grouped[$module]['resources'][$resource];
            $assignment = $granted->get($permission->id);

            $row['cells'][$permission->action] = [
                'permission_id' => $permission->id,
                'key' => $permission->key,
                'action' => $permission->action,
                'action_label' => PermissionCatalogLabels::action($permission->action),
                'granted' => $assignment !== null,
                'visibility' => ($assignment !== null && $assignment->visibility !== null)
                    ? $assignment->visibility->value
                    : $role->default_visibility->value,
                'is_sensitive' => $permission->is_sensitive,
                'org_scope_only' => $permission->org_scope_only,
                'label' => $permission->localizedLabel(),
            ];

            if (! in_array($permission->action, $grouped[$module]['actions'], true)) {
                $grouped[$module]['actions'][] = $permission->action;
            }

            unset($row);
        }

        foreach ($grouped as &$moduleGroup) {
            usort(
                $moduleGroup['actions'],
                static fn (string $left, string $right): int => ($actionOrder[$left] ?? 999) <=> ($actionOrder[$right] ?? 999),
            );
        }
        unset($moduleGroup);

        return [
            'modules' => $grouped,
            'actions' => PermissionRegistry::ALLOWED_ACTIONS,
            'users_affected' => $role->userAssignments()->whereNull('ends_on')->distinct('user_id')->count('user_id'),
        ];
    }
}
