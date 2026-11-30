<?php

declare(strict_types=1);

use Modules\Core\Money\Money;
use Modules\Platform\Database\Seeders\PlanSeeder;
use Modules\Platform\Models\Plan;
use Modules\Platform\Models\PlanModule;

it('is idempotent and seeds plans matching config/modules.php tiers', function (): void {
    $this->seed(PlanSeeder::class);
    $this->seed(PlanSeeder::class);

    expect(Plan::query()->count())->toBe(3);

    /** @var array<string, array{tier: string}> $manifest */
    $manifest = config('modules');

    $expectedCore = array_keys(array_filter(
        $manifest,
        static fn (array $meta): bool => $meta['tier'] === 'core',
    ));

    $expectedProfessional = array_keys(array_filter(
        $manifest,
        static fn (array $meta): bool => in_array($meta['tier'], ['core', 'standard'], true),
    ));

    $expectedEnterprise = array_keys($manifest);

    $essential = Plan::query()->where('code', 'essential')->firstOrFail();
    $professional = Plan::query()->where('code', 'professional')->firstOrFail();
    $enterprise = Plan::query()->where('code', 'enterprise')->firstOrFail();

    foreach ([$essential, $professional, $enterprise] as $plan) {
        expect($plan->display_price)->toBeNull()
            ->and($plan->currency)->toBe('PKR')
            ->and($plan->max_active_students)->toBeNull()
            ->and($plan->max_branches)->toBeNull()
            ->and($plan->storage_gb)->toBeNull()
            ->and($plan->sms_credits_monthly)->toBeNull()
            ->and($plan->is_public)->toBeTrue()
            ->and($plan->is_active)->toBeTrue();
    }

    expect($essential->modules()->pluck('module_key')->sort()->values()->all())
        ->toBe(collect($expectedCore)->sort()->values()->all())
        ->and($professional->modules()->pluck('module_key')->sort()->values()->all())
        ->toBe(collect($expectedProfessional)->sort()->values()->all())
        ->and($enterprise->modules()->pluck('module_key')->sort()->values()->all())
        ->toBe(collect($expectedEnterprise)->sort()->values()->all())
        ->and(PlanModule::query()->count())
        ->toBe(count($expectedCore) + count($expectedProfessional) + count($expectedEnterprise));

    // Verify DECIMAL(15,2) + MoneyCast round-trip on MySQL
    $essential->display_price = Money::fromDecimalString('15000.50');
    $essential->save();

    $reloaded = Plan::query()->findOrFail($essential->id);
    expect($reloaded->display_price)->toBeInstanceOf(Money::class)
        ->and($reloaded->display_price?->toDecimalString())->toBe('15000.50');
});
