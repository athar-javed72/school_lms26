<?php

declare(strict_types=1);

namespace Modules\Platform\Providers;

use Modules\Core\Support\ModuleServiceProvider;

final class PlatformServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'platform';

    protected function routeFiles(): array
    {
        return [];
    }
}
