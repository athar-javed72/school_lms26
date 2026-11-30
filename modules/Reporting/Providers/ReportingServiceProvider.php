<?php

declare(strict_types=1);

namespace Modules\Reporting\Providers;

use Modules\Core\Support\ModuleServiceProvider;

final class ReportingServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'reporting';

    protected function routeFiles(): array
    {
        return [];
    }
}
