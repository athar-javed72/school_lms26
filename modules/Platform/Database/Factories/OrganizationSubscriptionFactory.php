<?php

declare(strict_types=1);

namespace Modules\Platform\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Organization\Models\Organization;
use Modules\Platform\Enums\SubscriptionStatus;
use Modules\Platform\Models\OrganizationSubscription;
use Modules\Platform\Models\Plan;

/**
 * @extends Factory<OrganizationSubscription>
 */
final class OrganizationSubscriptionFactory extends Factory
{
    protected $model = OrganizationSubscription::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'plan_id' => static function (): int {
                $existing = Plan::query()->value('id');
                if ($existing !== null) {
                    return (int) $existing;
                }

                return (int) Plan::query()->create([
                    'code' => 'plan-'.Str::lower(Str::random(6)),
                    'name' => 'Starter Plan',
                    'currency' => 'PKR',
                    'is_public' => true,
                    'is_active' => true,
                ])->id;
            },
            'status' => SubscriptionStatus::Active,
            'starts_on' => now()->toDateString(),
            'ends_on' => null,
            'billing_cycle' => 'monthly',
            'notes' => null,
        ];
    }
}
