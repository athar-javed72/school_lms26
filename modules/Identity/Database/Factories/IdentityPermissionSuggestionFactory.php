<?php

declare(strict_types=1);

namespace Modules\Identity\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Core\Enums\Portal;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Models\IdentityPermissionSuggestion;
use Modules\Identity\Models\Permission;
use Modules\Identity\Models\Role;

/**
 * @extends Factory<IdentityPermissionSuggestion>
 */
final class IdentityPermissionSuggestionFactory extends Factory
{
    protected $model = IdentityPermissionSuggestion::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $orgId = Tenancy::current()->organizationId;
        $roleId = Role::query()->where('organization_id', $orgId)->value('id')
            ?? Role::factory()->create()->id;

        $suffix = Str::lower(Str::random(6));
        $permission = Permission::query()->create([
            'key' => "identity.sug_{$suffix}.view",
            'module' => 'identity',
            'resource' => "sug_{$suffix}",
            'action' => 'view',
            'label_en' => 'Suggested Permission',
            'label_ur' => 'تجویز کردہ اجازت',
            'is_sensitive' => false,
            'org_scope_only' => false,
            'allowed_scope_types' => ['organization', 'institution', 'branch'],
            'portal' => Portal::App,
            'release' => 'R1',
            'default_template_roles' => [],
            'is_deprecated' => false,
        ]);

        return [
            'role_id' => $roleId,
            'permission_id' => $permission->id,
            'dismissed_at' => null,
        ];
    }
}
