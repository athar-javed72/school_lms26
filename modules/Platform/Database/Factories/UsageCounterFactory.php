<?php

declare(strict_types=1);

namespace Modules\Platform\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Organization\Models\Organization;
use Modules\Platform\Models\UsageCounter;

/**
 * @extends Factory<UsageCounter>
 */
final class UsageCounterFactory extends Factory
{
    protected $model = UsageCounter::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'counter_date' => now()->toDateString(),
            'metric' => 'active_students',
            'value' => 0,
        ];
    }
}
