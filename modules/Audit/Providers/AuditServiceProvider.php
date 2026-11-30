<?php

declare(strict_types=1);

namespace Modules\Audit\Providers;

use Modules\Core\Support\ModuleServiceProvider;

final class AuditServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'audit';

    protected function routeFiles(): array
    {
        return [];
    }
}
