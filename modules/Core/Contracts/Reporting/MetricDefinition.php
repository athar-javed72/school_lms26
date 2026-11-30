<?php

declare(strict_types=1);

namespace Modules\Core\Contracts\Reporting;

interface MetricDefinition
{
    public function key(): string;

    public function moduleKey(): string;

    public function labelKey(): string;
}
