<?php

declare(strict_types=1);

namespace Modules\Academic\Definitions;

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
                group: 'academics',
                labelKey: 'academic::navigation.sessions_and_classes',
                route: 'app.academic.sessions.index',
                permission: 'academic.session.view',
                moduleKey: 'academic',
                sortOrder: 100,
                icon: 'calendar-check',
            ),
            new NavigationItem(
                portal: 'app',
                group: 'academics',
                labelKey: 'academic::navigation.subjects',
                route: 'app.academic.subjects.index',
                permission: 'academic.subject.view',
                moduleKey: 'academic',
                sortOrder: 110,
                icon: 'book-open',
            ),
            new NavigationItem(
                portal: 'app',
                group: 'academics',
                labelKey: 'academic::navigation.levels_and_groups',
                route: 'app.academic.education_levels.index',
                permission: 'academic.education_level.view',
                moduleKey: 'academic',
                sortOrder: 120,
                icon: 'graduation-cap',
            ),
        ];
    }
}
