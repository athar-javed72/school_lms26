<?php

declare(strict_types=1);

namespace Modules\Core\Actions;

use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Models\PeriodLock;
use Modules\Core\Services\PeriodLockService;
use Modules\Core\Support\Period\PeriodOpenItemRegistry;

final class LockPeriod
{
    public function __construct(
        private readonly PeriodLockService $locks,
        private readonly PeriodOpenItemRegistry $openItems,
    ) {}

    public function execute(
        string $module,
        ?int $branchId,
        string $periodStart,
        string $periodEnd,
        int $userId,
        ?string $reason,
    ): PeriodLock {
        $blockers = $this->openItems->blockers($module, $branchId, $periodStart, $periodEnd);
        if ($blockers !== []) {
            throw new DomainRuleViolation(
                errorCode: 'core.period_open_items',
                translationKey: 'core::errors.period_open_items',
                context: ['items' => implode(' ', $blockers)],
            );
        }

        return $this->locks->lock($module, $branchId, $periodStart, $periodEnd, $userId, $reason);
    }
}
