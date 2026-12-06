<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Identity\Models\User;
use Tests\Support\ActsAsRole;
use Tests\Support\TwoTenantFixture;

beforeEach(function (): void {
    ensureIdentityPermissionsSynced();
    $fixture = TwoTenantFixture::create();
    $this->fixture = $fixture;
    $this->host = $fixture->tenantA['domain']->domain;
    ActsAsRole::ensureTenantRbacReady($fixture->orgA);

    Route::middleware('portal.guardian')->get('/_test/portal/guardian', static fn () => response('guardian-ok'));
    Route::middleware('portal.student')->get('/_test/portal/student', static fn () => response('student-ok'));
});

it('denies the app portal when the user has no active staff assignment', function (): void {
    $user = User::factory()->inOrganization($this->fixture->orgA)->create();

    $this->actingAs($user)
        ->get("http://{$this->host}/app/identity/profile")
        ->assertForbidden();
});

it('denies guardian and student portals until PH-04 resolvers are registered', function (): void {
    $user = actingAsRole('cashier', organization: $this->fixture->orgA, branch: $this->fixture->tenantA['branch1']);

    $this->actingAs($user)
        ->get("http://{$this->host}/_test/portal/guardian")
        ->assertForbidden();

    $this->actingAs($user)
        ->get("http://{$this->host}/_test/portal/student")
        ->assertForbidden();
});
