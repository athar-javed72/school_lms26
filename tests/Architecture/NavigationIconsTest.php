<?php

declare(strict_types=1);

use Modules\Core\Contracts\Navigation\NavigationItem;
use Modules\Core\Contracts\Navigation\NavigationRegistry;

it('requires every navigation item to reference an icon file that exists', function (): void {
    /** @var NavigationRegistry $registry */
    $registry = app(NavigationRegistry::class);
    $items = $registry->all();

    expect($items)->not->toBeEmpty();

    $missing = [];
    foreach ($items as $item) {
        expect($item)->toBeInstanceOf(NavigationItem::class);

        $icon = $item->icon;
        if (! is_string($icon) || $icon === '') {
            $missing[] = "{$item->portal}/{$item->route} has no icon";

            continue;
        }

        $path = resource_path("svg/icons/{$icon}.svg");
        if (! is_file($path)) {
            $missing[] = "{$item->portal}/{$item->route} icon [{$icon}] is missing at resources/svg/icons/{$icon}.svg";
        }
    }

    expect($missing)->toBeEmpty(implode(PHP_EOL, $missing));
});
