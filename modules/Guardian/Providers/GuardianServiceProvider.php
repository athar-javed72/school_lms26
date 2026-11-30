<?php

declare(strict_types=1);

namespace Modules\Guardian\Providers;

use Modules\Core\Support\ModuleServiceProvider;

final class GuardianServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'guardian';

    protected function routeFiles(): array
    {
        return [];
    }
}
