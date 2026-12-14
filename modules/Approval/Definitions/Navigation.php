<?php

declare(strict_types=1);

namespace Modules\Approval\Definitions;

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
                labelKey: 'approval::navigation.approvals',
                route: 'app.approval.inbox.index',
                permission: null,
                moduleKey: 'approval',
                sortOrder: 20,
                icon: 'check-circle',
                badgeKey: 'approval.pending_for_me',
                baseline: true,
            ),
            new NavigationItem(
                portal: 'app',
                group: 'home',
                labelKey: 'approval::navigation.my_requests',
                route: 'app.approval.my_requests.index',
                permission: null,
                moduleKey: 'approval',
                sortOrder: 25,
                icon: 'file-text',
                baseline: true,
            ),
            new NavigationItem(
                portal: 'app',
                group: 'operations',
                labelKey: 'approval::navigation.all_requests',
                route: 'app.approval.requests.index',
                permission: 'approval.request.view',
                moduleKey: 'approval',
                sortOrder: 170,
                icon: 'list-checks',
            ),
            new NavigationItem(
                portal: 'app',
                group: 'settings',
                labelKey: 'approval::navigation.workflows',
                route: 'app.approval.workflows.index',
                permission: 'approval.workflow.view',
                moduleKey: 'approval',
                sortOrder: 220,
                icon: 'settings',
            ),
            new NavigationItem(
                portal: 'app',
                group: 'home',
                labelKey: 'approval::navigation.delegations',
                route: 'app.approval.delegations.index',
                permission: null,
                moduleKey: 'approval',
                sortOrder: 30,
                icon: 'users',
                baseline: true,
            ),
        ];
    }
}
