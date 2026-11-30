<?php

declare(strict_types=1);

namespace Modules\Discipline\Providers;

use Modules\Core\Support\ModuleServiceProvider;

final class DisciplineServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'discipline';

    protected function routeFiles(): array
    {
        return [];
    }
}
