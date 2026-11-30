<?php

declare(strict_types=1);

namespace Modules\Academic\Providers;

use Modules\Core\Support\ModuleServiceProvider;

final class AcademicServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'academic';

    protected function routeFiles(): array
    {
        return [];
    }
}
