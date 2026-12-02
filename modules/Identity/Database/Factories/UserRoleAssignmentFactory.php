<?php

declare(strict_types=1);

namespace Modules\Identity\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserRoleAssignment;

/**
 * @extends Factory<UserRoleAssignment>
 */
final class UserRoleAssignmentFactory extends Factory
{
    protected $model = UserRoleAssignment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $orgId = Tenancy::current()->organizationId;
        $userId = User::factory()->create()->id;
        $roleId = Role::query()->where('organization_id', $orgId)->value('id')
            ?? Role::factory()->create()->id;

        return [
            'user_id' => $userId,
            'role_id' => $roleId,
            'scope_type' => ScopeType::Organization,
            'scope_id' => null,
            'visibility' => null,
            'starts_on' => now()->toDateString(),
            'ends_on' => null,
            'assigned_by' => $userId,
            'reason' => 'Factory role assignment',
        ];
    }
}
