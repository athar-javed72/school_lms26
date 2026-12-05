<?php

declare(strict_types=1);

namespace Modules\Core\Support\Period;

interface PeriodOpenItemCheck
{
    public function module(): string;

    /**
     * @return list<string> Translated blocker messages. Empty means the period may lock.
     */
    public function blockers(?int $branchId, string $periodStart, string $periodEnd): array;
}
