<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use Modules\Core\Enums\Portal;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Definitions\RoleTemplates;
use Modules\Identity\Models\Permission;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\RolePermission;
use Modules\Organization\Models\Organization;

final class SeedRoleTemplatesForOrganization
{
    public function execute(Organization|int $organization): int
    {
        $organizationId = $organization instanceof Organization ? (int) $organization->id : $organization;

        $created = 0;

        Tenancy::actAs($organizationId);

        foreach (RoleTemplates::tenant() as $template) {
            $role = Role::query()->firstOrCreate(
                ['slug' => $template['slug']],
                [
                    'name' => $template['name_en'],
                    'name_ur' => $template['name_ur'],
                    'portal' => $template['portal']->value,
                    'template_slug' => $template['slug'],
                    'template_version' => $template['template_version'],
                    'is_customized' => false,
                    'is_locked' => $template['is_locked'],
                    'default_visibility' => $template['default_visibility']->value,
                    'requires_two_factor' => $template['requires_two_factor'],
                ],
            );

            if ($role->wasRecentlyCreated) {
                $created++;
            }
        }

        $permissions = Permission::query()
            ->where('is_deprecated', false)
            ->get();

        $rolesBySlug = Role::query()
            ->get()
            ->keyBy(static fn (Role $role): string => $role->slug);

        foreach ($permissions as $permission) {
            if ($permission->portal !== Portal::App) {
                continue;
            }

            foreach ($permission->default_template_roles as $roleSlug => $visibilityOverride) {
                if ($roleSlug === 'org_owner') {
                    continue;
                }

                $role = $rolesBySlug->get($roleSlug);
                if ($role === null) {
                    continue;
                }

                if (in_array($roleSlug, ['student', 'guardian'], true)) {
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
            }
        }

        $ownerRole = $rolesBySlug->get('org_owner');
        if ($ownerRole !== null) {
            $appPermissions = $permissions->where('portal', Portal::App);

            foreach ($appPermissions as $permission) {
                RolePermission::query()->updateOrCreate(
                    [
                        'role_id' => $ownerRole->id,
                        'permission_id' => $permission->id,
                    ],
                    [
                        'visibility' => VisibilityLevel::Organization,
                    ],
                );
            }
        }

        return $created;
    }
}
