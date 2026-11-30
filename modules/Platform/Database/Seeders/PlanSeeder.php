<?php

declare(strict_types=1);

namespace Modules\Platform\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Platform\Models\Plan;
use Modules\Platform\Models\PlanModule;

final class PlanSeeder extends Seeder
{
    public function run(): void
    {
        /** @var array<string, array{folder: string, code: string, tier: string, release: string, provider: class-string, depends_on: list<string>}> $manifest */
        $manifest = config('modules', []);

        $coreKeys = [];
        $standardAndCoreKeys = [];
        $allKeys = array_keys($manifest);

        foreach ($manifest as $moduleKey => $meta) {
            if ($meta['tier'] === 'core') {
                $coreKeys[] = $moduleKey;
                $standardAndCoreKeys[] = $moduleKey;
            } elseif ($meta['tier'] === 'standard') {
                $standardAndCoreKeys[] = $moduleKey;
            }
        }

        $definitions = [
            'essential' => [
                'name' => 'Essential',
                'description' => 'Core school and college operations.',
                'modules' => $coreKeys,
            ],
            'professional' => [
                'name' => 'Professional',
                'description' => 'Core and standard management modules.',
                'modules' => $standardAndCoreKeys,
            ],
            'enterprise' => [
                'name' => 'Enterprise',
                'description' => 'Complete suite including all add-on modules.',
                'modules' => $allKeys,
            ],
        ];

        foreach ($definitions as $code => $definition) {
            $plan = Plan::query()->updateOrCreate(
                ['code' => $code],
                [
                    'name' => $definition['name'],
                    'description' => $definition['description'],
                    'display_price' => null,
                    'currency' => 'PKR',
                    'max_active_students' => null,
                    'max_branches' => null,
                    'storage_gb' => null,
                    'sms_credits_monthly' => null,
                    'is_public' => true,
                    'is_active' => true,
                ],
            );

            $desiredModules = $definition['modules'];

            PlanModule::query()
                ->where('plan_id', $plan->id)
                ->whereNotIn('module_key', $desiredModules)
                ->delete();

            foreach ($desiredModules as $moduleKey) {
                PlanModule::query()->firstOrCreate([
                    'plan_id' => $plan->id,
                    'module_key' => $moduleKey,
                ]);
            }
        }
    }
}
