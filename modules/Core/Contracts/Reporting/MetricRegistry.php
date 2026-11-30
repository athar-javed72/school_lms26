<?php

declare(strict_types=1);

namespace Modules\Core\Contracts\Reporting;

interface MetricRegistry
{
    public function register(MetricDefinition $metric): void;

    public function get(string $key): ?MetricDefinition;

    /**
     * @return list<MetricDefinition>
     */
    public function all(): array;
}
