<?php

declare(strict_types=1);

namespace Modules\Administration\Providers;

use Modules\Core\Support\ModuleServiceProvider;

final class AdministrationServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'administration';

    protected function routeFiles(): array
    {
        return [];
    }
}
