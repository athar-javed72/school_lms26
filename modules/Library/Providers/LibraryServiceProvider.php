<?php

declare(strict_types=1);

namespace Modules\Library\Providers;

use Modules\Core\Support\ModuleServiceProvider;

final class LibraryServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'library';

    protected function routeFiles(): array
    {
        return [];
    }
}
