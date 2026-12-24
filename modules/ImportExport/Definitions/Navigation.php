<?php

declare(strict_types=1);

namespace Modules\ImportExport\Definitions;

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
                labelKey: 'import_export::navigation.imports',
                route: 'app.import_export.import_jobs.index',
                permission: 'import_export.history.view',
                moduleKey: 'import_export',
                sortOrder: 240,
                icon: 'upload',
            ),
            new NavigationItem(
                portal: 'app',
                group: 'my_work',
                labelKey: 'import_export::navigation.exports',
                route: 'app.import_export.export_jobs.index',
                moduleKey: 'import_export',
                sortOrder: 40,
                icon: 'download',
                baseline: true,
            ),
        ];
    }
}
