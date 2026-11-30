<?php

declare(strict_types=1);

namespace Modules\Inventory\Providers;

use Modules\Core\Support\ModuleServiceProvider;

final class InventoryServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'inventory';

    protected function routeFiles(): array
    {
        return [];
    }
}
