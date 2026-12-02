<?php

declare(strict_types=1);

namespace Modules\Identity\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Modules\Core\Enums\Portal;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Definitions\RoleTemplates;
use Modules\Identity\Models\IdentityPermissionSuggestion;
use Modules\Identity\Models\Permission;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\RolePermission;
use Modules\Identity\Support\PermissionRegistry;
use Modules\Organization\Models\Organization;

final class SyncPermissionsCommand extends Command
{
    protected $signature = 'identity:sync-permissions';

    protected $description = 'Sync the global permission catalog and template role grants (D05 5.13).';

    public function handle(PermissionRegistry $registry): int
    {
        $counts = [
            'upserted' => 0,
            'deprecated' => 0,
            'roles_updated' => 0,
            'suggestions' => 0,
            'platform_roles' => 0,
        ];

        $catalogKeys = $registry->keys();

        foreach ($registry->all() as $entry) {
            $permission = Permission::query()->updateOrCreate(
                ['key' => $entry['key']],
                [
                    'module' => $entry['module'],
                    'resource' => $entry['resource'],
                    'action' => $entry['action'],
                    'label_en' => $entry['label_en'],
                    'label_ur' => $entry['label_ur'],
                    'is_sensitive' => $entry['is_sensitive'],
                    'org_scope_only' => $entry['org_scope_only'],
                    'allowed_scope_types' => $entry['allowed_scope_types'],
                    'portal' => $entry['portal'],
                    'release' => $entry['release'],
                    'default_template_roles' => $entry['default_template_roles'],
                    'is_deprecated' => false,
                ],
            );

            if ($permission->wasRecentlyCreated || $permission->wasChanged()) {
                $counts['upserted']++;
            }
        }

        $deprecated = Permission::query()
            ->whereNotIn('key', $catalogKeys)
            ->where('is_deprecated', false)
            ->update(['is_deprecated' => true]);

        $counts['deprecated'] = (int) $deprecated;

        $permissionIndex = Permission::query()->get()->keyBy('key');

        Tenancy::bypass(function () use (&$counts, $permissionIndex): void {
            $organizationIds = Organization::query()->pluck('id')->map(static fn ($id): int => (int) $id)->all();

            foreach ($organizationIds as $organizationId) {
                Tenancy::actAs($organizationId);
                $suggestionCount = 0;
                $counts['roles_updated'] += $this->syncOrganizationRoles($organizationId, $permissionIndex, $suggestionCount);
                $counts['suggestions'] += $suggestionCount;
            }

            Tenancy::forget();

            $platformSuggestions = 0;
            $counts['platform_roles'] = $this->syncPlatformRoles($permissionIndex, $platformSuggestions);
            $counts['suggestions'] += $platformSuggestions;
        }, 'Sync permissions across all organizations and platform roles.');

        $this->info(sprintf(
            'Permissions synced: %d upserted, %d deprecated, %d role grant updates, %d suggestions, %d platform role updates.',
            $counts['upserted'],
            $counts['deprecated'],
            $counts['roles_updated'],
            $counts['suggestions'],
            $counts['platform_roles'],
        ));

        return self::SUCCESS;
    }

    /**
     * @param  Collection<string, Permission>  $permissionIndex
     */
    private function syncOrganizationRoles(int $organizationId, $permissionIndex, int &$suggestions): int
    {
        unset($organizationId);

        $updates = 0;
        $roles = Role::query()->get()->keyBy(static fn (Role $role): string => $role->template_slug ?? $role->slug);

        foreach ($permissionIndex as $permission) {
            if ($permission->portal !== Portal::App || $permission->is_deprecated) {
                continue;
            }

            foreach ($permission->default_template_roles as $roleSlug => $visibilityOverride) {
                if ($roleSlug === 'org_owner' || in_array($roleSlug, ['student', 'guardian'], true)) {
                    continue;
                }

                $role = $roles->get($roleSlug);
                if ($role === null) {
                    continue;
                }

                $visibility = is_string($visibilityOverride) && $visibilityOverride !== ''
                    ? VisibilityLevel::from($visibilityOverride)
                    : null;

                if ($role->is_customized) {
                    $hasGrant = RolePermission::query()
                        ->where('role_id', $role->id)
                        ->where('permission_id', $permission->id)
                        ->exists();

                    if (! $hasGrant) {
                        IdentityPermissionSuggestion::query()->firstOrCreate(
                            [
                                'role_id' => $role->id,
                                'permission_id' => $permission->id,
                            ],
                            [],
                        );
                        $suggestions++;
                    }

                    continue;
                }

                RolePermission::query()->updateOrCreate(
                    [
                        'role_id' => $role->id,
                        'permission_id' => $permission->id,
                    ],
                    [
                        'visibility' => $visibility,
                    ],
                );
                $updates++;
            }
        }

        $owner = $roles->get('org_owner');
        if ($owner !== null) {
            foreach ($permissionIndex as $permission) {
                if ($permission->portal !== Portal::App || $permission->is_deprecated) {
                    continue;
                }

                RolePermission::query()->updateOrCreate(
                    [
                        'role_id' => $owner->id,
                        'permission_id' => $permission->id,
                    ],
                    [
                        'visibility' => VisibilityLevel::Organization,
                    ],
                );
                $updates++;
            }
        }

        return $updates;
    }

    /**
     * @param  Collection<string, Permission>  $permissionIndex
     */
    private function syncPlatformRoles($permissionIndex, int &$suggestions): int
    {
        $updates = 0;

        foreach (RoleTemplates::platform() as $template) {
            $role = Role::query()->firstOrCreate(
                ['slug' => $template['slug']],
                [
                    'name' => $template['name_en'],
                    'name_ur' => $template['name_ur'],
                    'portal' => $template['portal']->value,
                    'template_slug' => $template['slug'],
                    'template_version' => $template['template_version'],
                    'is_customized' => false,
                    'is_locked' => false,
                    'default_visibility' => $template['default_visibility']->value,
                    'requires_two_factor' => $template['requires_two_factor'],
                ],
            );

            if ($role->wasRecentlyCreated) {
                $updates++;
            }
        }

        $roles = Role::query()->get()->keyBy(static fn (Role $role): string => $role->slug);

        foreach ($permissionIndex as $permission) {
            if ($permission->portal !== Portal::Platform || $permission->is_deprecated) {
                continue;
            }

            foreach ($permission->default_template_roles as $roleSlug => $visibilityOverride) {
                $role = $roles->get($roleSlug);
                if ($role === null) {
                    continue;
                }

                $visibility = is_string($visibilityOverride) && $visibilityOverride !== ''
                    ? VisibilityLevel::from($visibilityOverride)
                    : null;

                RolePermission::query()->updateOrCreate(
                    [
                        'role_id' => $role->id,
                        'permission_id' => $permission->id,
                    ],
                    [
                        'visibility' => $visibility,
                    ],
                );
                $updates++;
            }
        }

        $superAdmin = $roles->get('platform_super_admin');
        if ($superAdmin !== null) {
            foreach ($permissionIndex as $permission) {
                if ($permission->portal !== Portal::Platform || $permission->is_deprecated) {
                    continue;
                }

                RolePermission::query()->updateOrCreate(
                    [
                        'role_id' => $superAdmin->id,
                        'permission_id' => $permission->id,
                    ],
                    [
                        'visibility' => VisibilityLevel::Organization,
                    ],
                );
                $updates++;
            }
        }

        return $updates;
    }
}
