<?php

declare(strict_types=1);

namespace Modules\Identity\Definitions;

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
                group: 'my_work',
                labelKey: 'identity::navigation.profile',
                route: 'app.identity.profile.show',
                moduleKey: 'identity',
                sortOrder: 20,
                icon: 'id-card',
                baseline: true,
            ),
            new NavigationItem(
                portal: 'app',
                group: 'settings',
                labelKey: 'identity::navigation.users',
                route: 'app.identity.users.index',
                permission: 'identity.user.view',
                moduleKey: 'identity',
                sortOrder: 210,
                icon: 'users',
            ),
            new NavigationItem(
                portal: 'app',
                group: 'settings',
                labelKey: 'identity::navigation.roles',
                route: 'app.identity.roles.index',
                permission: 'identity.role.view',
                moduleKey: 'identity',
                sortOrder: 220,
                icon: 'shield',
            ),
        ];
    }
}
