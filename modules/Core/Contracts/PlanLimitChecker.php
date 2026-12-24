<?php

declare(strict_types=1);

namespace Modules\Core\Contracts;

interface PlanLimitChecker
{
    public function assertCanCreateBranch(int $organizationId): void;

    /**
     * Numeric plan limit (e.g. sms_credits_monthly) for the organization's active plan; null means unlimited.
     */
    public function limit(int $organizationId, string $column): ?int;
}
