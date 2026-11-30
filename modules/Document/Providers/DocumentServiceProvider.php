<?php

declare(strict_types=1);

namespace Modules\Document\Providers;

use Modules\Core\Support\ModuleServiceProvider;

final class DocumentServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'document';

    protected function routeFiles(): array
    {
        return [];
    }
}
