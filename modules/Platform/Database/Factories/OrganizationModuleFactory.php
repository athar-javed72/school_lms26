<?php

declare(strict_types=1);

namespace Modules\Platform\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Organization\Models\Organization;
use Modules\Platform\Models\OrganizationModule;

/**
 * @extends Factory<OrganizationModule>
 */
final class OrganizationModuleFactory extends Factory
{
    protected $model = OrganizationModule::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'module_key' => 'fee',
            'is_enabled' => true,
            'starts_on' => now()->toDateString(),
            'ends_on' => null,
            'limit_overrides' => null,
            'reason' => 'Plan entitlement',
            'granted_by' => null,
        ];
    }
}
