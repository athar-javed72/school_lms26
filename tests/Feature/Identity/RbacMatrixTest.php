<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Modules\Core\Enums\Portal;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Definitions\RoleTemplates;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\RolePermission;
use Tests\Fixtures\RbacMatrixBuilder;
use Tests\Support\ActsAsRole;
use Tests\Support\TwoTenantFixture;

it('matches seeded template role permissions to the rbac_matrix fixture', function (): void {
    $fixture = TwoTenantFixture::create();

    ActsAsRole::ensureTenantRbacReady($fixture->orgA);

    /** @var array<string, array<string, string|null|false>> $expectedMatrix */
    $expectedMatrix = require __DIR__.'/../../Fixtures/rbac_matrix.php';

    $tenantSlugs = array_map(
        static fn (array $template): string => $template['slug'],
        RoleTemplates::tenant(),
    );

    foreach ($expectedMatrix as $roleSlug => $expectedGrants) {
        if (! in_array($roleSlug, $tenantSlugs, true) || in_array($roleSlug, ['student', 'guardian'], true)) {
            continue;
        }

        inTenant($fixture->orgA, static function () use ($roleSlug, $expectedGrants): void {
            $role = Role::query()->where('slug', $roleSlug)->firstOrFail();

            $actual = RolePermission::query()
                ->where('role_id', $role->id)
                ->with('permission')
                ->get()
                ->mapWithKeys(static fn (RolePermission $row): array => [
                    $row->permission?->key ?? '' => $row->visibility?->value,
                ])
                ->filter(static fn (mixed $_, string $key): bool => $key !== '');

            foreach ($expectedGrants as $permissionKey => $expectedVisibility) {
                if ($expectedVisibility === false) {
                    expect($actual->has($permissionKey))->toBeFalse(
                        "Unexpected grant on role [{$roleSlug}] for [{$permissionKey}].",
                    );

                    continue;
                }

                expect($actual->has($permissionKey))->toBeTrue(
                    "Missing grant on role [{$roleSlug}] for [{$permissionKey}].",
                );
                expect($actual->get($permissionKey))->toBe($expectedVisibility);
            }
        });
    }
});

it('tracks platform template roles when resolved outside tenant scope', function (): void {
    ActsAsRole::ensurePermissionsSynced();
    Artisan::call('identity:sync-permissions');

    /** @var array<string, array<string, string|null|false>> $expectedMatrix */
    $expectedMatrix = require __DIR__.'/../../Fixtures/rbac_matrix.php';

    Tenancy::forget();

    foreach (['platform_super_admin', 'platform_support', 'platform_billing'] as $roleSlug) {
        $role = Role::query()->where('slug', $roleSlug)->firstOrFail();
        $expectedGrants = $expectedMatrix[$roleSlug] ?? [];

        foreach ($expectedGrants as $permissionKey => $expectedVisibility) {
            if ($expectedVisibility === false) {
                continue;
            }

            $permissionRow = RolePermission::query()
                ->where('role_id', $role->id)
                ->whereHas('permission', static fn ($q) => $q->where('key', $permissionKey))
                ->with('permission')
                ->first();

            expect($permissionRow)->not->toBeNull("Missing platform grant on [{$roleSlug}] for [{$permissionKey}].");
            expect($permissionRow->permission?->portal)->toBe(Portal::Platform);
            expect($permissionRow->visibility?->value)->toBe($expectedVisibility);
        }
    }
});

it('documents fixture expectation count', function (): void {
    /** @var array<string, array<string, string|null|false>> $matrix */
    $matrix = require __DIR__.'/../../Fixtures/rbac_matrix.php';

    expect(RbacMatrixBuilder::countExpectations($matrix))->toBeGreaterThan(0);
});
