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
                labelKey: 'academic::navigation.sessions',
                route: 'app.academic.sessions.index',
                permission: 'academic.session.view',
                moduleKey: 'academic',
                sortOrder: 100,
                icon: 'calendar-check',
            ),
            new NavigationItem(
                portal: 'app',
                group: 'academics',
                labelKey: 'academic::navigation.classes',
                route: 'app.academic.classes.index',
                permission: 'academic.class.view',
                moduleKey: 'academic',
                sortOrder: 110,
                icon: 'boxes',
            ),
            new NavigationItem(
                portal: 'app',
                group: 'academics',
                labelKey: 'academic::navigation.sections',
                route: 'app.academic.sections.index',
                permission: 'academic.section.view',
                moduleKey: 'academic',
                sortOrder: 120,
                icon: 'table',
            ),
            new NavigationItem(
                portal: 'app',
                group: 'academics',
                labelKey: 'academic::navigation.teaching_groups',
                route: 'app.academic.teaching_groups.index',
                permission: 'academic.teaching_group.view',
                moduleKey: 'academic',
                sortOrder: 130,
                icon: 'users',
            ),
            new NavigationItem(
                portal: 'app',
                group: 'academics',
                labelKey: 'academic::navigation.subjects',
                route: 'app.academic.subjects.index',
                permission: 'academic.subject.view',
                moduleKey: 'academic',
                sortOrder: 140,
                icon: 'book-open',
            ),
            new NavigationItem(
                portal: 'app',
                group: 'academics',
                labelKey: 'academic::navigation.levels_and_groups',
                route: 'app.academic.education_levels.index',
                permission: 'academic.education_level.view',
                moduleKey: 'academic',
                sortOrder: 150,
                icon: 'graduation-cap',
            ),
        ];
    }
}
