<?php

declare(strict_types=1);

namespace Modules\ExternalExam\Providers;

use Modules\Core\Support\ModuleServiceProvider;

final class ExternalExamServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'external_exam';

    protected function routeFiles(): array
    {
        return [];
    }
}
