<?php

declare(strict_types=1);

namespace Modules\Organization\Providers;

use Modules\Core\Support\ModuleServiceProvider;

final class OrganizationServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'organization';

    protected function routeFiles(): array
    {
        return [];
    }
}
