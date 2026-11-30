<?php

declare(strict_types=1);

namespace Modules\Admission\Providers;

use Modules\Core\Support\ModuleServiceProvider;

final class AdmissionServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'admission';

    protected function routeFiles(): array
    {
        return [];
    }
}
