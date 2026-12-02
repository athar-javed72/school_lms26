<?php

declare(strict_types=1);

namespace Modules\Identity\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Core\Enums\Portal;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Identity\Enums\PermissionOverrideEffect;
use Modules\Identity\Models\Permission;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserPermissionOverride;

/**
 * @extends Factory<UserPermissionOverride>
 */
final class UserPermissionOverrideFactory extends Factory
{
    protected $model = UserPermissionOverride::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $userId = User::factory()->create()->id;
        $permission = Permission::query()->first();

        if (! $permission instanceof Permission) {
            $suffix = Str::lower(Str::random(6));
            $permission = Permission::query()->create([
                'key' => "identity.factory_{$suffix}.view",
                'module' => 'identity',
                'resource' => "factory_{$suffix}",
                'action' => 'view',
                'label_en' => 'Factory Permission',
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
            'user_id' => $userId,
            'permission_id' => $permission->id,
            'effect' => PermissionOverrideEffect::Grant,
            'scope_type' => ScopeType::Organization,
            'scope_id' => null,
            'visibility' => VisibilityLevel::Organization,
            'reason' => 'Factory permission override reason',
            'expires_at' => null,
            'granted_by' => $userId,
            'revoked_at' => null,
            'revoked_by' => null,
        ];
    }
}
