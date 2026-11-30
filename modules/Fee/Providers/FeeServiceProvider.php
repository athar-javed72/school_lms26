<?php

declare(strict_types=1);

namespace Modules\Fee\Providers;

use Modules\Core\Support\ModuleServiceProvider;

final class FeeServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'fee';

    protected function routeFiles(): array
    {
        return [];
    }
}
