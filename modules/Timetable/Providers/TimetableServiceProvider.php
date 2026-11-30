<?php

declare(strict_types=1);

namespace Modules\Timetable\Providers;

use Modules\Core\Support\ModuleServiceProvider;

final class TimetableServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'timetable';

    protected function routeFiles(): array
    {
        return [];
    }
}
