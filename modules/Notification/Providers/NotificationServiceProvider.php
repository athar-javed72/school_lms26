<?php

declare(strict_types=1);

namespace Modules\Notification\Providers;

use Modules\Core\Support\ModuleServiceProvider;

final class NotificationServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'notification';

    protected function routeFiles(): array
    {
        return [];
    }
}
