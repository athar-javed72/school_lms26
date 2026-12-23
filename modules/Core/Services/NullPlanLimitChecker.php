<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use Modules\Core\Contracts\PlanLimitChecker;

final class NullPlanLimitChecker implements PlanLimitChecker
{
    public function assertCanCreateBranch(int $organizationId): void {}

    public function limit(int $organizationId, string $column): ?int
    {
        return null;
    }
}
