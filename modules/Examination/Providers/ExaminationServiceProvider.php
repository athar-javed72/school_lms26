<?php

declare(strict_types=1);

namespace Modules\Examination\Providers;

use Modules\Core\Support\ModuleServiceProvider;

final class ExaminationServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'examination';

    protected function routeFiles(): array
    {
        return [];
    }
}
