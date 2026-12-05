<?php

declare(strict_types=1);

namespace Modules\Platform\Definitions;

use Modules\Core\Contracts\Navigation\NavigationItem;

final class Navigation
{
    /**
     * @return list<NavigationItem>
     */
    public static function items(): array
    {
        return [
            new NavigationItem('platform', 'platform', 'platform::navigation.organizations', 'platform.platform.organizations.index', 'platform.organization.view', 'platform', 10, 'landmark'),
            new NavigationItem('platform', 'platform', 'platform::navigation.plans', 'platform.platform.plans.index', 'platform.plan.view', 'platform', 20, 'boxes'),
            new NavigationItem('platform', 'platform', 'platform::navigation.entitlements', 'platform.platform.module_entitlements.edit', 'platform.module_entitlement.view', 'platform', 30, 'list-checks'),
            new NavigationItem('platform', 'platform', 'platform::navigation.usage', 'platform.platform.usage.index', 'platform.usage.view', 'platform', 40, 'bar-chart-3'),
            new NavigationItem('platform', 'platform', 'platform::navigation.support', 'platform.platform.support_access.index', 'platform.support_access.view', 'platform', 50, 'shield'),
            new NavigationItem('platform', 'platform', 'platform::navigation.announcements', 'platform.platform.announcements.index', 'platform.announcement.view', 'platform', 60, 'megaphone'),
            new NavigationItem('platform', 'platform', 'platform::navigation.users', 'platform.identity.platform_users.index', 'platform.organization.manage', 'platform', 70, 'users'),
            new NavigationItem('platform', 'platform', 'platform::navigation.health', 'platform.platform.health.show', 'platform.organization.view', 'platform', 80, 'monitor-play'),
            new NavigationItem('app', 'settings', 'platform::navigation.support_grants', 'app.platform.support_access_grants.index', 'platform.support_access.approve', 'platform', 280, 'shield'),
        ];
    }
}
