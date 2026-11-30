<?php

declare(strict_types=1);

namespace Modules\Attendance\Providers;

use Modules\Core\Support\ModuleServiceProvider;

final class AttendanceServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'attendance';

    protected function routeFiles(): array
    {
        return [];
    }
}
