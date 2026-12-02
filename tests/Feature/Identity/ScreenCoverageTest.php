<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Identity\Actions\SeedRoleTemplatesForOrganization;
use Tests\Support\ActsAsRole;
use Tests\Support\TwoTenantFixture;

it('defines every listed screen route and returns success for authorized users', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;

    ActsAsRole::ensureTenantRbacReady($fixture->orgA);

    /** @var list<array<string, mixed>> $screens */
    $screens = require __DIR__.'/../../Fixtures/screens.php';

    foreach ($screens as $screen) {
        expect(Route::has($screen['route']))->toBeTrue("Missing route [{$screen['route']}] for {$screen['id']}.");

        $params = inTenant($fixture->orgA, static fn () => ($screen['route_params'])($fixture));

        foreach ($params as $value) {
            expect($value)->not->toBeNull();
        }

        $actor = inTenant($fixture->orgA, static function () use ($fixture, $screen) {
            $branch = $fixture->tenantA['branch1'];

            return actingAsRole(
                match ($screen['permission']) {
                    'identity.user.manage', 'identity.user.delete' => 'org_admin',
                    'identity.role.update', 'identity.role.create', 'identity.role.view' => 'org_owner',
                    'identity.role_assignment.assign' => 'principal',
                    'identity.permission_override.view' => 'it_admin',
                    'identity.effective_permission.view' => 'org_admin',
                    'identity.session.manage' => 'it_admin',
                    'identity.trusted_device.view' => 'it_admin',
                    default => 'org_admin',
                },
                organization: $fixture->orgA,
                branch: $branch,
            );
        });

        if (($screen['method'] ?? 'GET') !== 'GET') {
            continue;
        }

        $path = route($screen['route'], $params, absolute: false);

        test()->actingAs($actor)
            ->get("http://{$host}{$path}")
            ->assertSuccessful();
    }
});