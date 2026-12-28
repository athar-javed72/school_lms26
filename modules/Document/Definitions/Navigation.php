<?php

declare(strict_types=1);

namespace Modules\Document\Definitions;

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
                labelKey: 'document::navigation.documents',
                route: 'app.document.templates.index',
                permission: 'document.template.view',
                moduleKey: 'document',
                sortOrder: 250,
                icon: 'file-text',
            ),
        ];
    }
}
