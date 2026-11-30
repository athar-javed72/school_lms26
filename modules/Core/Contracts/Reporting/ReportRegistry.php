<?php

declare(strict_types=1);

namespace Modules\Core\Contracts\Reporting;

interface ReportRegistry
{
    public function register(ReportDefinition $report): void;

    public function get(string $key): ?ReportDefinition;

    /**
     * @return list<ReportDefinition>
     */
    public function all(): array;
}
