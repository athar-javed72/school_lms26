<?php

declare(strict_types=1);

namespace Modules\HR\Providers;

use Modules\Core\Support\ModuleServiceProvider;

final class HRServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'hr';

    protected function routeFiles(): array
    {
        return [];
    }
}
