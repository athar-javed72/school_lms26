<?php

declare(strict_types=1);

namespace Modules\Core\Definitions;

use Modules\Core\Contracts\Navigation\NavigationItem;

final class Navigation
{
    /**
     * @return list<NavigationItem>
     */
    public static function items(): array
    {
        return [
            new NavigationItem(
                portal: 'app',
                group: 'home',
                labelKey: 'core::navigation.home',
                route: 'app.home',
                baseline: true,
                icon: 'layout-dashboard',
                sortOrder: 10,
            ),
            new NavigationItem(
                portal: 'guardian',
                group: 'home',
                labelKey: 'core::navigation.home',
                route: 'guardian.home',
                baseline: true,
                icon: 'layout-dashboard',
                sortOrder: 10,
            ),
            new NavigationItem(
                portal: 'student',
                group: 'home',
                labelKey: 'core::navigation.home',
                route: 'student.home',
                baseline: true,
                icon: 'layout-dashboard',
                sortOrder: 10,
            ),
            new NavigationItem(
                portal: 'platform',
                group: 'home',
                labelKey: 'core::navigation.home',
                route: 'platform.home',
                baseline: true,
                icon: 'layout-dashboard',
                sortOrder: 5,
            ),
            new NavigationItem(
                portal: 'app',
                group: 'operations',
                labelKey: 'core::navigation.period_locks',
                route: 'app.core.period_locks.index',
                permission: 'core.period_lock.view',
                moduleKey: 'core',
                sortOrder: 180,
                icon: 'lock',
            ),
        ];
    }
}
