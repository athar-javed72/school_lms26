<?php

declare(strict_types=1);

namespace Modules\Identity\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Core\Enums\Portal;
use Modules\Identity\Models\Permission;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\RolePermission;

/**
 * @extends Factory<RolePermission>
 */
final class RolePermissionFactory extends Factory
{
    protected $model = RolePermission::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $permission = Permission::query()->first();

        if ($permission === null) {
            $permission = Permission::query()->create([
                'key' => 'identity.role_permission.factory_'.uniqid(),
                'module' => 'identity',
                'resource' => 'role_permission',
                'action' => 'view',
                'label_en' => 'Factory permission',
                'label_ur' => 'فیکٹری اجازت',
                'is_sensitive' => false,
                'org_scope_only' => false,
                'allowed_scope_types' => ['organization', 'institution', 'branch'],
                'portal' => Portal::App,
                'release' => 'R1',
                'default_template_roles' => [],
                'is_deprecated' => false,
            ]);
        }

        return [
            'role_id' => Role::factory(),
            'permission_id' => $permission->id,
            'visibility' => null,
        ];
    }
}
