<?php

declare(strict_types=1);

namespace Modules\Leave\Providers;

use Modules\Core\Support\ModuleServiceProvider;

final class LeaveServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'leave';

    protected function routeFiles(): array
    {
        return [];
    }
}
