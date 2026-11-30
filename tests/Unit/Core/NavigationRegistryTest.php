<?php

declare(strict_types=1);

use Modules\Core\Adapters\VirusScanning\NullScanner;
use Modules\Core\Contracts\Navigation\NavigationItem;
use Modules\Core\Support\Registries\NavigationRegistryImpl;

it('filters and sorts navigation items by portal, entitlement, and permission', function (): void {
    $registry = new NavigationRegistryImpl;

    $registry->addMany([
        new NavigationItem(
            portal: 'app',
            group: 'finance',
            labelKey: 'fee::nav.vouchers',
            route: 'app.fee.vouchers.index',
            permission: 'fee.voucher.view',
            moduleKey: 'fee',
            sortOrder: 20,
        ),
        new NavigationItem(
            portal: 'app',
            group: 'home',
            labelKey: 'core::nav.home',
            route: 'app.home',
            permission: null,
            moduleKey: 'core',
            sortOrder: 1,
        ),
        new NavigationItem(
            portal: 'app',
            group: 'operations',
            labelKey: 'library::nav.books',
            route: 'app.library.books.index',
            permission: 'library.book.view',
            moduleKey: 'library',
            sortOrder: 30,
        ),
        new NavigationItem(
            portal: 'guardian',
            group: 'home',
            labelKey: 'guardian::nav.home',
            route: 'guardian.home',
            permission: null,
            moduleKey: 'core',
            sortOrder: 1,
        ),
    ]);

    $items = $registry->forPortal(
        portal: 'app',
        isEntitled: static fn (string $module): bool => in_array($module, ['core', 'fee'], true),
        hasPermission: static fn (string $permission): bool => $permission === 'fee.voucher.view',
    );

    expect($items)->toHaveCount(2)
        ->and($items[0]->route)->toBe('app.home')
        ->and($items[1]->route)->toBe('app.fee.vouchers.index');
});

it('NullScanner always reports clean', function (): void {
    $scanner = new NullScanner;

    expect($scanner->scan('/tmp/nonexistent-file.pdf'))->toBeTrue();
});
