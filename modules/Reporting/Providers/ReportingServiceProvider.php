<?php

declare(strict_types=1);

namespace Modules\Reporting\Providers;

use Modules\Core\Contracts\Attention\AttentionItemRegistry as AttentionItemRegistryContract;
use Modules\Core\Contracts\Dashboard\DashboardWidgetRegistry as DashboardWidgetRegistryContract;
use Modules\Core\Support\ModuleServiceProvider;
use Modules\Reporting\Contributions\AttentionWidget;
use Modules\Reporting\Support\AttentionItemRegistry;
use Modules\Reporting\Support\DashboardWidgetRegistry;

final class ReportingServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'reporting';

    public function register(): void
    {
        $this->app->singleton(DashboardWidgetRegistryContract::class, DashboardWidgetRegistry::class);
        $this->app->singleton(AttentionItemRegistryContract::class, AttentionItemRegistry::class);
    }

    protected function routeFiles(): array
    {
        return ['home', 'app', 'platform'];
    }

    protected function contributions(): void
    {
        $registry = $this->app->make(DashboardWidgetRegistryContract::class);
        $registry->register($this->app->make(AttentionWidget::class));
    }
}
