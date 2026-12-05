<?php

declare(strict_types=1);

namespace Modules\Audit\Definitions;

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
                group: 'settings',
                labelKey: 'audit::navigation.logs',
                route: 'app.audit.logs.index',
                permission: 'audit.log.view',
                moduleKey: 'audit',
                sortOrder: 260,
                icon: 'shield',
            ),
            new NavigationItem(
                portal: 'platform',
                group: 'platform',
                labelKey: 'audit::navigation.platform_logs',
                route: 'platform.audit.logs.index',
                permission: 'platform.audit.view',
                moduleKey: 'audit',
                sortOrder: 90,
                icon: 'shield',
            ),
        ];
    }
}
