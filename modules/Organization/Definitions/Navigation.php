<?php

declare(strict_types=1);

namespace Modules\Organization\Definitions;

use Modules\Core\Contracts\Navigation\NavigationItem;

final class Navigation
{
    /**
     * @return list<NavigationItem>
     */
    public static function items(): array
    {
        return [
            new NavigationItem('app', 'settings', 'organization::navigation.profile', 'app.organization.profile.show', 'organization.profile.view', 'organization', 200, 'landmark'),
            new NavigationItem('app', 'settings', 'organization::navigation.structure', 'app.organization.structure.show', 'organization.institution.view', 'organization', 201, 'boxes'),
            new NavigationItem('app', 'settings', 'organization::navigation.institutions', 'app.organization.institutions.index', 'organization.institution.view', 'organization', 202, 'graduation-cap'),
            new NavigationItem('app', 'settings', 'organization::navigation.branches', 'app.organization.branches.index', 'organization.branch.view', 'organization', 203, 'home'),
            new NavigationItem('app', 'settings', 'organization::navigation.bank_accounts', 'app.organization.bank_accounts.index', 'organization.bank_account.view', 'organization', 204, 'wallet'),
            new NavigationItem('app', 'settings', 'organization::navigation.departments', 'app.organization.departments.index', 'organization.department.view', 'organization', 205, 'users'),
            new NavigationItem('app', 'settings', 'organization::navigation.shifts', 'app.organization.shifts.index', 'organization.shift.view', 'organization', 206, 'clock'),
            new NavigationItem('app', 'settings', 'organization::navigation.rooms', 'app.organization.rooms.index', 'organization.room.view', 'organization', 207, 'layout-dashboard'),
        ];
    }
}
