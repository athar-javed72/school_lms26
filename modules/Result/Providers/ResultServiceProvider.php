<?php

declare(strict_types=1);

namespace Modules\Result\Providers;

use Modules\Core\Support\ModuleServiceProvider;

final class ResultServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'result';

    protected function routeFiles(): array
    {
        return [];
    }
}
