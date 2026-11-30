<?php

declare(strict_types=1);

namespace Modules\Transport\Providers;

use Modules\Core\Support\ModuleServiceProvider;

final class TransportServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'transport';

    protected function routeFiles(): array
    {
        return [];
    }
}
