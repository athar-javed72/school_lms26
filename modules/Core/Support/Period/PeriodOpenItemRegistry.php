<?php

declare(strict_types=1);

namespace Modules\Core\Support\Period;

final class PeriodOpenItemRegistry
{
    /**
     * @var list<PeriodOpenItemCheck>
     */
    private array $checks = [];

    public function register(PeriodOpenItemCheck $check): void
    {
        $this->checks[] = $check;
    }

    /**
     * @return list<string>
     */
    public function blockers(string $module, ?int $branchId, string $periodStart, string $periodEnd): array
    {
        $messages = [];

        foreach ($this->checks as $check) {
            if ($check->module() !== $module) {
                continue;
            }

            foreach ($check->blockers($branchId, $periodStart, $periodEnd) as $message) {
                $messages[] = $message;
            }
        }

        return $messages;
    }
}
