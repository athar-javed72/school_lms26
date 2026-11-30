<?php

declare(strict_types=1);

namespace Modules\Approval\Providers;

use Modules\Core\Support\ModuleServiceProvider;

final class ApprovalServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'approval';

    protected function routeFiles(): array
    {
        return [];
    }
}
