<?php

declare(strict_types=1);

namespace Modules\Settings\Providers;

use Modules\Core\Support\ModuleServiceProvider;

final class SettingsServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'settings';

    protected function routeFiles(): array
    {
        return [];
    }
}
