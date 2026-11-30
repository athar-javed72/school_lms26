<?php

declare(strict_types=1);

namespace Modules\Identity\Providers;

use Modules\Core\Support\ModuleServiceProvider;

final class IdentityServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'identity';

    protected function routeFiles(): array
    {
        return [];
    }
}
