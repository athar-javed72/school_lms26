<?php

declare(strict_types=1);

namespace Modules\Learning\Providers;

use Modules\Core\Support\ModuleServiceProvider;

final class LearningServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'learning';

    protected function routeFiles(): array
    {
        return [];
    }
}
