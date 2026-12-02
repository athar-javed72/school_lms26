<?php

declare(strict_types=1);

use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Mail;
use Modules\Audit\Models\LoginEvent;
use Modules\Core\Enums\LoginEventType;
use Modules\Core\Enums\ScopeType;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserRoleAssignment;
use Modules\Identity\Rules\PasswordPolicy;
use Tests\Support\ActsAsRole;
use Tests\Support\TwoTenantFixture;

beforeEach(function (): void {
    ensureIdentityPermissionsSynced();
    Mail::fake();
});

it('signs in with mobile, email, and username on the tenant host', function (): void {
    $this->withoutMiddleware(ThrottleRequests::class);
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    $branch = $fixture->tenantA['branch1'];

    $user = User::factory()->inOrganization($fixture->orgA)->create([
        'email' => 'signin@alpha.darsora.test',
        'mobile_e164' => '+923001234567',
        'username' => 'alpha_signin',
    ]);

    ActsAsRole::ensureTenantRbacReady($fixture->orgA);
    inTenant($fixture->orgA, static function () use ($user, $branch): void {
        $role = Role::query()->where('slug', 'cashier')->firstOrFail();
        UserRoleAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'scope_type' => ScopeType::Branch,
            'scope_id' => $branch->id,
            'starts_on' => now()->toDateString(),
            'assigned_by' => $user->id,
            'reason' => 'Sign-in test assignment',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);
    });

    foreach (['+923001234567', '03001234567', 'signin@alpha.darsora.test', 'alpha_signin'] as $identifier) {
        $this->get("http://{$host}/login");
        postLogin($this, $host, $identifier)->assertRedirect();
        $this->assertAuthenticatedAs($user);
        $this->post("http://{$host}/logout")->assertRedirect();
        $this->assertGuest();
    }
});

it('returns a generic failed message for a wrong password without revealing the account', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;

    User::factory()->inOrganization($fixture->orgA)->create([
        'email' => 'known@alpha.darsora.test',
    ]);

    $this->get("http://{$host}/login");

    postLogin($this, $host, 'known@alpha.darsora.test', 'NotThePassword!')
        ->assertSessionHasErrors(['identifier' => __('identity::auth.failed')]);

    postLogin($this, $host, 'nobody@alpha.darsora.test', 'NotThePassword!')
        ->assertSessionHasErrors(['identifier' => __('identity::auth.failed')]);
});

it('refuses inactive and locked users', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;

    User::factory()->inOrganization($fixture->orgA)->inactive()->create([
        'email' => 'inactive@alpha.darsora.test',
    ]);
    User::factory()->inOrganization($fixture->orgA)->locked()->create([
        'email' => 'locked@alpha.darsora.test',
    ]);

    $this->get("http://{$host}/login");

    postLogin($this, $host, 'inactive@alpha.darsora.test')
        ->assertSessionHasErrors(['identifier' => __('identity::auth.failed')]);

    postLogin($this, $host, 'locked@alpha.darsora.test')
        ->assertSessionHasErrors(['identifier']);
});

it('locks the account after 10 failed attempts and records a lockout login_event', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;

    $user = User::factory()->inOrganization($fixture->orgA)->create([
        'email' => 'lockme@alpha.darsora.test',
    ]);

    $this->withoutMiddleware(ThrottleRequests::class);
    $this->get("http://{$host}/login");

    for ($i = 0; $i < 10; $i++) {
        postLogin($this, $host, (string) $user->email, 'wrong-password');
    }

    $user->refresh();

    expect($user->status)->toBe(UserStatus::Locked)
        ->and($user->locked_until)->not->toBeNull()
        ->and($user->locked_until?->isFuture())->toBeTrue();

    $lockout = LoginEvent::query()
        ->where('event', LoginEventType::Lockout->value)
        ->where('user_id', $user->id)
        ->first();

    expect($lockout)->not->toBeNull();
});

it('returns 429 when the auth rate limiter is exceeded', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    $identifier = 'throttled-'.uniqid().'@alpha.darsora.test';

    $this->get("http://{$host}/login");

    for ($i = 0; $i < 5; $i++) {
        postLogin($this, $host, $identifier, 'wrong-password');
    }

    postLogin($this, $host, $identifier, 'wrong-password')
        ->assertStatus(429);
});

it('requires a 12-character password for sensitive-permission staff', function (): void {
    $fixture = TwoTenantFixture::create();
    ActsAsRole::ensureTenantRbacReady($fixture->orgA);
    $user = actingAsRole('org_owner', organization: $fixture->orgA, branch: $fixture->tenantA['branch1']);

    expect(PasswordPolicy::forUser($user)->minimumLength())->toBe(12);
});
