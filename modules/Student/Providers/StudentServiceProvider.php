<?php

declare(strict_types=1);

namespace Modules\Student\Providers;

use Modules\Core\Support\ModuleServiceProvider;

final class StudentServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'student';

    protected function routeFiles(): array
    {
        return [];
    }
}
