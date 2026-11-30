<?php

declare(strict_types=1);

namespace Modules\Communication\Providers;

use Modules\Core\Support\ModuleServiceProvider;

final class CommunicationServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'communication';

    protected function routeFiles(): array
    {
        return [];
    }
}
