<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Modules\Audit\Models\LoginEvent;
use Modules\Core\Enums\LoginEventType;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\PlatformUserRole;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;
use Modules\Identity\Services\Fortify\AuthenticateUser;
use Modules\Organization\Enums\OrganizationStatus;
use Modules\Platform\Actions\ChangeTenantState;
use Tests\Support\TwoTenantFixture;

beforeEach(function (): void {
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-02 10:00:00', 'Asia/Karachi'));
    ensureIdentityPermissionsSynced();
    Mail::fake();
    test()->withoutMiddleware(ThrottleRequests::class);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function authRequest(string $host, string $identifier, string $password = 'Password123!'): Request
{
    $request = Request::create(
        "http://{$host}/login",
        'POST',
        [
            'identifier' => $identifier,
            'password' => $password,
        ],
        server: [
            'HTTP_HOST' => $host,
            'REMOTE_ADDR' => '203.0.113.10',
        ],
    );

    app()->instance('request', $request);

    return $request;
}

it('authenticates tenant users by username email and mobile on the tenant host', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    Tenancy::actAs($fixture->orgA, $fixture->tenantA['branch1']);

    $user = User::factory()->inOrganization($fixture->orgA)->create([
        'email' => 'auth-paths@alpha.darsora.test',
        'username' => 'auth_paths',
        'mobile_e164' => '+923001112244',
        'password' => Hash::make('Password123!'),
        'status' => UserStatus::Active,
        'failed_login_count' => 2,
    ]);

    $authenticate = app(AuthenticateUser::class);

    foreach (['auth_paths', 'auth-paths@alpha.darsora.test', '+923001112244', '03001112244'] as $identifier) {
        $authenticated = $authenticate(authRequest($host, $identifier));
        expect($authenticated)->not->toBeNull()
            ->and($authenticated?->is($user))->toBeTrue()
            ->and($authenticated?->failed_login_count)->toBe(0)
            ->and($authenticated?->last_login_ip)->toBe('203.0.113.10');
    }
});

it('authenticates platform users only on the platform host', function (): void {
    $platformHost = (string) config('darsora.hosts.platform');
    $fixture = TwoTenantFixture::create();
    $tenantHost = $fixture->tenantA['domain']->domain;

    $platformUser = User::factory()->platformUser()->create([
        'email' => 'platform-auth@darsora.test',
        'username' => 'platform_auth',
        'password' => Hash::make('Password123!'),
    ]);
    $role = Role::query()->withoutGlobalScopes()->where('slug', 'platform_super_admin')->firstOrFail();
    PlatformUserRole::query()->create([
        'user_id' => $platformUser->id,
        'role_id' => $role->id,
        'assigned_by' => $platformUser->id,
        'reason' => 'Platform auth behaviour',
        'created_at' => now(),
    ]);

    $authenticate = app(AuthenticateUser::class);

    expect($authenticate(authRequest($platformHost, 'platform-auth@darsora.test'))?->is($platformUser))->toBeTrue();

    // Platform accounts are organization_id null, so tenant-host lookup misses them (no user found).
    Tenancy::actAs($fixture->orgA);
    expect($authenticate(authRequest($tenantHost, 'platform-auth@darsora.test')))->toBeNull();
});

it('refuses inactive locked and temporarily locked users', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    Tenancy::actAs($fixture->orgA);

    $inactive = User::factory()->inOrganization($fixture->orgA)->inactive()->create([
        'email' => 'inactive-auth@alpha.darsora.test',
        'password' => Hash::make('Password123!'),
    ]);
    $lockedStatus = User::factory()->inOrganization($fixture->orgA)->create([
        'email' => 'locked-status@alpha.darsora.test',
        'password' => Hash::make('Password123!'),
        'status' => UserStatus::Locked,
    ]);
    $lockedUntil = User::factory()->inOrganization($fixture->orgA)->create([
        'email' => 'locked-until@alpha.darsora.test',
        'password' => Hash::make('Password123!'),
        'status' => UserStatus::Active,
        'locked_until' => CarbonImmutable::now()->addMinutes(10),
    ]);

    $authenticate = app(AuthenticateUser::class);

    expect(static fn () => $authenticate(authRequest($host, (string) $inactive->email)))
        ->toThrow(ValidationException::class)
        ->and(static fn () => $authenticate(authRequest($host, (string) $lockedStatus->email)))
        ->toThrow(ValidationException::class)
        ->and(static fn () => $authenticate(authRequest($host, (string) $lockedUntil->email)))
        ->toThrow(ValidationException::class);
});

it('refuses tenant users on the platform host and records lockout login events after ten failures', function (): void {
    $platformHost = (string) config('darsora.hosts.platform');
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    Tenancy::actAs($fixture->orgA);

    $tenantUser = User::factory()->inOrganization($fixture->orgA)->create([
        'email' => 'tenant-on-platform@alpha.darsora.test',
        'password' => Hash::make('Password123!'),
    ]);

    $authenticate = app(AuthenticateUser::class);
    expect($authenticate(authRequest($platformHost, (string) $tenantUser->email)))->toBeNull();

    $target = User::factory()->inOrganization($fixture->orgA)->create([
        'email' => 'lockout-auth@alpha.darsora.test',
        'password' => Hash::make('Password123!'),
        'failed_login_count' => 0,
    ]);

    for ($i = 0; $i < 9; $i++) {
        expect($authenticate(authRequest($host, (string) $target->email, 'wrong-password')))->toBeNull();
    }

    expect(static fn () => $authenticate(authRequest($host, (string) $target->email, 'wrong-password')))
        ->toThrow(ValidationException::class);

    $target->refresh();
    expect($target->status)->toBe(UserStatus::Locked)
        ->and($target->locked_until)->not->toBeNull();

    $lockout = LoginEvent::query()
        ->where('event', LoginEventType::Lockout->value)
        ->where('user_id', $target->id)
        ->first();

    expect($lockout)->not->toBeNull()
        ->and($lockout?->portal)->toBe('app');
});

it('refuses sign-in when the organization is archived', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    $user = User::factory()->inOrganization($fixture->orgA)->create([
        'email' => 'archived-org@alpha.darsora.test',
        'password' => Hash::make('Password123!'),
    ]);

    app(ChangeTenantState::class)->execute(
        $fixture->orgA->fresh(),
        OrganizationStatus::Archived,
        'School closed permanently for the season.',
    );

    Tenancy::actAs($fixture->orgA->fresh());

    expect(static fn () => app(AuthenticateUser::class)(authRequest($host, (string) $user->email)))
        ->toThrow(ValidationException::class);
});

it('redirects must_change_password holders of sensitive permissions to the password form', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    $branch = $fixture->tenantA['branch1'];

    // must_change_password is enforced inside RequireTwoFactor only when 2FA is required
    // (sensitive permission or platform user).
    $user = actingAsRole('org_owner', organization: $fixture->orgA, branch: $branch);
    $user->forceFill([
        'must_change_password' => true,
        'password' => Hash::make('Password123!'),
        'two_factor_secret' => null,
        'two_factor_recovery_codes' => null,
        'two_factor_confirmed_at' => null,
    ])->save();

    $this->flushSession();
    $this->get("http://{$host}/login");
    postLogin($this, $host, (string) $user->email)->assertRedirect();

    $this->get("http://{$host}/app/identity/profile")
        ->assertRedirect(route('app.identity.password.edit'));
});

it('requires two-factor setup for sensitive permission holders after login', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;

    $user = actingAsRole('org_owner', organization: $fixture->orgA, branch: $fixture->tenantA['branch1']);
    $user->forceFill([
        'must_change_password' => false,
        'password' => Hash::make('Password123!'),
        'two_factor_secret' => null,
        'two_factor_recovery_codes' => null,
        'two_factor_confirmed_at' => null,
    ])->save();

    $this->flushSession();
    $this->get("http://{$host}/login");
    postLogin($this, $host, (string) $user->email)->assertRedirect();

    $this->get("http://{$host}/app/identity/profile")
        ->assertRedirect(route('app.identity.two_factor.edit'));
});
