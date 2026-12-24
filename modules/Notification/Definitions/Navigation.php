<?php

declare(strict_types=1);

namespace Modules\Notification\Definitions;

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
                labelKey: 'notification::navigation.notifications',
                route: 'app.notification.notifications.index',
                permission: null,
                moduleKey: 'notification',
                sortOrder: 15,
                icon: 'bell',
                baseline: true,
            ),
            new NavigationItem(
                portal: 'platform',
                group: 'home',
                labelKey: 'notification::navigation.notifications',
                route: 'platform.notification.notifications.index',
                permission: null,
                moduleKey: 'notification',
                sortOrder: 15,
                icon: 'bell',
                baseline: true,
            ),
            new NavigationItem(
                portal: 'app',
                group: 'settings',
                labelKey: 'notification::navigation.templates',
                route: 'app.notification.templates.index',
                permission: 'notification.template.view',
                moduleKey: 'notification',
                sortOrder: 230,
                icon: 'file-text',
            ),
            new NavigationItem(
                portal: 'app',
                group: 'settings',
                labelKey: 'notification::navigation.rules',
                route: 'app.notification.rules.index',
                permission: 'notification.rule.view',
                moduleKey: 'notification',
                sortOrder: 231,
                icon: 'list-checks',
            ),
            new NavigationItem(
                portal: 'app',
                group: 'settings',
                labelKey: 'notification::navigation.providers',
                route: 'app.notification.providers.index',
                permission: 'notification.provider.view',
                moduleKey: 'notification',
                sortOrder: 232,
                icon: 'send',
            ),
            new NavigationItem(
                portal: 'app',
                group: 'settings',
                labelKey: 'notification::navigation.delivery_logs',
                route: 'app.notification.delivery_logs.index',
                permission: 'notification.delivery_log.view',
                moduleKey: 'notification',
                sortOrder: 233,
                icon: 'table',
            ),
            new NavigationItem(
                portal: 'app',
                group: 'settings',
                labelKey: 'notification::navigation.broadcasts',
                route: 'app.notification.broadcasts.create',
                permission: 'notification.broadcast.create',
                moduleKey: 'notification',
                sortOrder: 234,
                icon: 'megaphone',
            ),
        ];
    }
}
