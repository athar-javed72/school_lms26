<?php

declare(strict_types=1);

namespace Modules\Organization\Contracts;

interface OnboardingSteps
{
    public function register(string $key, string $labelKey, string $route, int $sort = 100): void;

    /**
     * @return list<array{key: string, label_key: string, route: string, sort: int, completed: bool}>
     */
    public function steps(): array;

    public function complete(string $key, int $userId): void;
}
