<?php

declare(strict_types=1);

namespace Modules\Accounting\Providers;

use Modules\Core\Support\ModuleServiceProvider;

final class AccountingServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'accounting';

    protected function routeFiles(): array
    {
        return [];
    }
}
