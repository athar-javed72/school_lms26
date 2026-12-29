<?php

declare(strict_types=1);

namespace Modules\Organization\Support;

use Carbon\CarbonImmutable;
use Modules\Organization\Contracts\OnboardingSteps;
use Modules\Organization\Models\OrganizationOnboardingStep;

final class OnboardingStepRegistry implements OnboardingSteps
{
    /**
     * @var list<array{key: string, label_key: string, route: string, sort: int}>
     */
    private array $steps = [];

    public function register(string $key, string $labelKey, string $route, int $sort = 100): void
    {
        $this->steps[] = [
            'key' => $key,
            'label_key' => $labelKey,
            'route' => $route,
            'sort' => $sort,
        ];
    }

    /**
     * @return list<array{key: string, label_key: string, route: string, sort: int, completed: bool}>
     */
    public function steps(): array
    {
        $completed = OrganizationOnboardingStep::query()->pluck('step_key')->all();
        $steps = $this->steps;
        usort($steps, static fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);

        return array_map(static function (array $step) use ($completed): array {
            $step['completed'] = in_array($step['key'], $completed, true);

            return $step;
        }, $steps);
    }

    public function complete(string $key, int $userId): void
    {
        OrganizationOnboardingStep::query()->updateOrCreate(
            ['step_key' => $key],
            [
                'completed_at' => CarbonImmutable::now(),
                'completed_by' => $userId,
                'updated_by' => $userId,
            ],
        );
    }
}
