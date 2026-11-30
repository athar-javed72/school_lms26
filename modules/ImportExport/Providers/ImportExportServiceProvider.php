<?php

declare(strict_types=1);

namespace Modules\ImportExport\Providers;

use Modules\Core\Support\ModuleServiceProvider;

final class ImportExportServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'import_export';

    protected function routeFiles(): array
    {
        return [];
    }
}
