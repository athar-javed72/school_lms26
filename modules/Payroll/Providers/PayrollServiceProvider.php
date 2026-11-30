<?php

declare(strict_types=1);

namespace Modules\Payroll\Providers;

use Modules\Core\Support\ModuleServiceProvider;

final class PayrollServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'payroll';

    protected function routeFiles(): array
    {
        return [];
    }
}
