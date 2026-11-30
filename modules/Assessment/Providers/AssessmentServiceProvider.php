<?php

declare(strict_types=1);

namespace Modules\Assessment\Providers;

use Modules\Core\Support\ModuleServiceProvider;

final class AssessmentServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'assessment';

    protected function routeFiles(): array
    {
        return [];
    }
}
