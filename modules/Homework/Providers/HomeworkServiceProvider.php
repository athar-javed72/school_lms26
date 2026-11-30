<?php

declare(strict_types=1);

namespace Modules\Homework\Providers;

use Modules\Core\Support\ModuleServiceProvider;

final class HomeworkServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'homework';

    protected function routeFiles(): array
    {
        return [];
    }
}
