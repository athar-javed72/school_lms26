<?php

declare(strict_types=1);

namespace Modules\Platform\Providers;

use Modules\Core\Contracts\Dashboard\DashboardWidgetRegistry;
use Modules\Core\Contracts\EntitlementChecker;
use Modules\Core\Contracts\ImpersonationHandoff;
use Modules\Core\Contracts\Navigation\NavigationRegistry;
use Modules\Core\Contracts\PlanLimitChecker;
use Modules\Core\Contracts\Tenancy\TenantResolver;
use Modules\Core\Contracts\TenantHostResolver;
use Modules\Core\Support\ModuleServiceProvider;
use Modules\Platform\Contributions\NewOrganizationsWidget;
use Modules\Platform\Contributions\SupportSessionsWidget;
use Modules\Platform\Contributions\SystemHealthWidget;
use Modules\Platform\Contributions\TenantsByStateWidget;
use Modules\Platform\Contributions\UsageLimitsWidget;
use Modules\Platform\Contributions\WebhookFailuresWidget;
use Modules\Platform\Definitions\Navigation;
use Modules\Platform\Models\PlatformAnnouncement;
use Modules\Platform\Models\SupportAccessGrant;
use Modules\Platform\Services\DomainTenantResolver;
use Modules\Platform\Services\EntitlementService;
use Modules\Platform\Services\ImpersonationToken;
use Modules\Platform\Services\LimitEnforcer;
use Modules\Platform\Services\PrimaryTenantHost;
use Modules\Platform\Support\TenantDataPurgerRegistry;

final class PlatformServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'platform';

    public function register(): void
    {
        $this->app->singleton(TenantResolver::class, DomainTenantResolver::class);
        $this->app->singleton(EntitlementChecker::class, EntitlementService::class);
        $this->app->singleton(TenantHostResolver::class, PrimaryTenantHost::class);
        $this->app->singleton(ImpersonationHandoff::class, ImpersonationToken::class);
        $this->app->singleton(PlanLimitChecker::class, LimitEnforcer::class);
        $this->app->singleton(EntitlementService::class);
        $this->app->singleton(TenantDataPurgerRegistry::class);
    }

    protected function routeFiles(): array
    {
        return ['app', 'platform'];
    }

    protected function contributions(): void
    {
        /** @var NavigationRegistry $navigation */
        $navigation = $this->app->make(NavigationRegistry::class);
        $navigation->addMany(Navigation::items());

        $widgets = $this->app->make(DashboardWidgetRegistry::class);
        $widgets->register(new TenantsByStateWidget);
        $widgets->register(new NewOrganizationsWidget);
        $widgets->register(new SupportSessionsWidget);
        $widgets->register($this->app->make(SystemHealthWidget::class));
        $widgets->register(new WebhookFailuresWidget);
        $widgets->register(new UsageLimitsWidget);
    }

    protected function morphMap(): array
    {
        return [
            'support_access_grant' => SupportAccessGrant::class,
            'platform_announcement' => PlatformAnnouncement::class,
        ];
    }
}
