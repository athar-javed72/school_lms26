<?php

declare(strict_types=1);

use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Route;
use Modules\Core\Tenancy\Tenancy;
use Tests\Support\ActsAsRole;
use Tests\Support\TwoTenantFixture;

it('defines every listed screen route and returns success for authorized users', function (): void {
    test()->withoutMiddleware([
        ThrottleRequests::class,
    ]);

    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;

    ActsAsRole::ensureTenantRbacReady($fixture->orgA);
    platformSuperAdmin();

    /** @var list<array<string, mixed>> $screens */
    $screens = require __DIR__.'/../../Fixtures/screens.php';

    foreach ($screens as $screen) {
        expect(Route::has($screen['route']))->toBeTrue("Missing route [{$screen['route']}] for {$screen['id']}.");

        $params = inTenant($fixture->orgA, static fn () => ($screen['route_params'])($fixture));

        foreach ($params as $value) {
            expect($value)->not->toBeNull();
        }

        if (($screen['method'] ?? 'GET') !== 'GET') {
            continue;
        }

        $path = route($screen['route'], $params, absolute: false);
        $isGuestAuth = in_array($screen['route'], [
            'auth.login',
            'auth.otp.request.show',
            'auth.otp.verify.show',
            'auth.password.request.show',
            'auth.password.reset.show',
            'auth.platform.login',
        ], true);

        if (($screen['portal'] ?? '') === 'platform') {
            Tenancy::current()->reset();
            $actor = platformSuperAdmin();
            $platformHost = (string) config('darsora.hosts.platform');

            test()->withSession(['auth.two_factor_confirmed' => true])
                ->actingAs($actor)
                ->get("http://{$platformHost}{$path}")
                ->assertSuccessful();

            continue;
        }

        if ($isGuestAuth) {
            $url = $screen['route'] === 'auth.platform.login'
                ? route('auth.platform.login')
                : "http://{$host}{$path}";

            $response = test()->get($url);

            // Reset form without a token redirects to the request screen (SCR-IAM-004).
            if ($screen['route'] === 'auth.password.reset.show') {
                $response->assertRedirect();
            } else {
                $response->assertSuccessful();
            }

            continue;
        }

        $actor = inTenant($fixture->orgA, static function () use ($fixture, $screen) {
            $branch = $fixture->tenantA['branch1'];

            return actingAsRole(
                match ($screen['permission']) {
                    'identity.user.manage', 'identity.user.delete' => 'org_admin',
                    'identity.role.update', 'identity.role.create', 'identity.role.view' => 'org_owner',
                    'identity.role_assignment.assign' => 'principal',
                    'document.issued.issue' => 'principal',
                    'academic.session.manage' => 'principal',
                    'academic.class_subject.update' => 'principal',
                    'identity.permission_override.view' => 'it_admin',
                    'identity.effective_permission.view' => 'org_admin',
                    'identity.session.manage' => 'it_admin',
                    'identity.trusted_device.view' => 'it_admin',
                    'platform.support_access.approve', 'organization.branch.manage', 'organization.onboarding.manage', 'audit.log.export' => 'org_owner',
                    default => str_starts_with((string) ($screen['permission'] ?? ''), 'organization.') ? 'org_owner' : 'org_admin',
                },
                organization: $fixture->orgA,
                branch: $branch,
            );
        });

        $session = ['auth.two_factor_confirmed' => true];
        if ($screen['route'] === 'auth.two_factor.challenge') {
            $session = [];
        }

        test()->withSession($session)
            ->actingAs($actor)
            ->get("http://{$host}{$path}")
            ->assertSuccessful();
    }
});
