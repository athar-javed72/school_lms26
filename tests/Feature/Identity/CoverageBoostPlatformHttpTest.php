<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;
use Modules\Identity\Enums\OtpChannel;
use Modules\Identity\Models\PlatformUserRole;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\TrustedDevice;
use Modules\Identity\Models\User;
use Modules\Identity\Notifications\PasswordResetMail;
use Modules\Identity\Services\OrganizationPasswordBroker;
use PragmaRX\Google2FA\Google2FA;
use Tests\Support\TwoTenantFixture;

beforeEach(function (): void {
    ensureIdentityPermissionsSynced();
    Mail::fake();
});

function platformHost(): string
{
    return (string) config('darsora.hosts.platform');
}

function createPlatformSuperAdmin(array $attributes = []): User
{
    $role = Role::query()->withoutGlobalScopes()->where('slug', 'platform_super_admin')->firstOrFail();

    $user = User::factory()->platformUser()->create(array_merge([
        'must_change_password' => false,
        'password' => Hash::make('Password123!'),
        'two_factor_secret' => null,
        'two_factor_recovery_codes' => null,
        'two_factor_confirmed_at' => null,
    ], $attributes));

    PlatformUserRole::query()->create([
        'user_id' => $user->id,
        'role_id' => $role->id,
        'assigned_by' => $user->id,
        'reason' => 'Platform HTTP coverage',
        'created_at' => now(),
    ]);

    return User::query()->withoutGlobalScopes()->findOrFail($user->id);
}

function createPlatformBillingUser(): User
{
    $role = Role::query()->withoutGlobalScopes()->where('slug', 'platform_billing')->firstOrFail();
    $encrypter = Fortify::currentEncrypter();

    $user = User::factory()->platformUser()->create([
        'must_change_password' => false,
        'two_factor_secret' => $encrypter->encrypt('billing-2fa-secret'),
        'two_factor_recovery_codes' => $encrypter->encrypt(json_encode(['BILLING-RC1'], JSON_THROW_ON_ERROR)),
        'two_factor_confirmed_at' => now(),
    ]);

    PlatformUserRole::query()->create([
        'user_id' => $user->id,
        'role_id' => $role->id,
        'assigned_by' => $user->id,
        'reason' => 'Billing only operator',
        'created_at' => now(),
    ]);

    return User::query()->withoutGlobalScopes()->findOrFail($user->id);
}

it('covers platform profile and password screens with updates', function (): void {
    $host = platformHost();
    $admin = platformCoverageAdmin();

    test()->withServerVariables(['HTTP_HOST' => $host])
        ->actingAs($admin)
        ->withSession(['auth.two_factor_confirmed' => true, 'preferred_urdu_font' => 'nastaliq'])
        ->get("http://{$host}/platform/identity/profile")
        ->assertOk();

    test()->withServerVariables(['HTTP_HOST' => $host])
        ->actingAs($admin)
        ->withSession(['auth.two_factor_confirmed' => true])
        ->put("http://{$host}/platform/identity/profile", [
            'name' => 'Platform Admin Updated',
            'name_ur' => 'پلیٹ فارم',
            'locale' => 'ur',
            'urdu_font' => 'naskh',
        ])
        ->assertRedirect();

    $admin->refresh();
    expect($admin->name)->toBe('Platform Admin Updated')
        ->and($admin->locale)->toBe('ur');

    test()->withServerVariables(['HTTP_HOST' => $host])
        ->actingAs($admin)
        ->withSession(['auth.two_factor_confirmed' => true])
        ->get("http://{$host}/platform/identity/password")
        ->assertOk();

    test()->withServerVariables(['HTTP_HOST' => $host])
        ->actingAs($admin)
        ->withSession(['auth.two_factor_confirmed' => true])
        ->put("http://{$host}/platform/identity/password", [
            'current_password' => 'Password123!',
            'password' => 'Platform-New-456!',
            'password_confirmation' => 'Platform-New-456!',
        ])
        ->assertRedirect();
});

it('walks platform two-factor setup enable confirm and recovery regeneration', function (): void {
    $host = platformHost();
    $user = createPlatformSuperAdmin();

    test()->withServerVariables(['HTTP_HOST' => $host])
        ->actingAs($user)
        ->get("http://{$host}/platform/identity/two-factor")
        ->assertOk();

    $user = $user->fresh();
    expect($user->two_factor_secret)->not->toBeNull();

    test()->withServerVariables(['HTTP_HOST' => $host])
        ->actingAs($user)
        ->get("http://{$host}/platform/identity/two-factor?step=2")
        ->assertOk();

    test()->withServerVariables(['HTTP_HOST' => $host])
        ->actingAs($user)
        ->post("http://{$host}/platform/identity/two-factor/enable", [])
        ->assertRedirect(route('platform.identity.two_factor.edit', ['step' => 2]));

    $secret = decrypt((string) $user->fresh()->two_factor_secret);
    $code = app(Google2FA::class)->getCurrentOtp($secret);

    test()->withServerVariables(['HTTP_HOST' => $host])
        ->actingAs($user->fresh())
        ->post("http://{$host}/platform/identity/two-factor/confirm", [
            'code' => $code,
        ])
        ->assertRedirect(route('platform.identity.two_factor.edit', ['step' => 3]));

    $confirmed = $user->fresh();
    expect($confirmed->two_factor_confirmed_at)->not->toBeNull();

    test()->withServerVariables(['HTTP_HOST' => $host])
        ->actingAs($confirmed)
        ->post("http://{$host}/platform/identity/two-factor/recovery", [])
        ->assertRedirect(route('platform.identity.two_factor.edit', ['step' => 3]));

    test()->withServerVariables(['HTTP_HOST' => $host])
        ->actingAs($confirmed)
        ->get("http://{$host}/platform/identity/two-factor?step=3")
        ->assertOk();
});

it('skips platform recovery regeneration until two-factor is confirmed', function (): void {
    $host = platformHost();
    $provider = app(TwoFactorAuthenticationProvider::class);
    $secret = $provider->generateSecretKey();
    $user = createPlatformSuperAdmin([
        'two_factor_secret' => encrypt($secret),
        'two_factor_recovery_codes' => encrypt(json_encode(['PENDING-RC'], JSON_THROW_ON_ERROR)),
        'two_factor_confirmed_at' => null,
    ]);

    test()->withServerVariables(['HTTP_HOST' => $host])
        ->actingAs($user)
        ->post("http://{$host}/platform/identity/two-factor/recovery", [])
        ->assertRedirect(route('platform.identity.two_factor.edit'));
});

it('lists platform sessions and revokes other sessions and trusted devices', function (): void {
    config(['session.driver' => 'database']);

    $host = platformHost();
    $user = platformCoverageAdmin();
    $otherSessionId = Str::random(40);

    DB::table('sessions')->insert([
        'id' => $otherSessionId,
        'organization_id' => null,
        'user_id' => $user->id,
        'ip_address' => '203.0.113.10',
        'user_agent' => 'CoverageBot/1.0',
        'payload' => base64_encode(serialize([])),
        'last_activity' => now()->timestamp,
    ]);

    $device = TrustedDevice::factory()->create([
        'user_id' => $user->id,
        'organization_id' => null,
    ]);

    $this->withServerVariables(['HTTP_HOST' => $host])
        ->actingAs($user)
        ->withSession(['auth.two_factor_confirmed' => true])
        ->get("http://{$host}/platform/identity/sessions")
        ->assertOk();

    $this->withServerVariables(['HTTP_HOST' => $host])
        ->actingAs($user)
        ->from("http://{$host}/platform/identity/sessions")
        ->delete("http://{$host}/platform/identity/sessions/{$otherSessionId}")
        ->assertRedirect();

    expect(DB::table('sessions')->where('id', $otherSessionId)->exists())->toBeFalse();

    test()->withServerVariables(['HTTP_HOST' => $host])
        ->actingAs($user)
        ->withSession(['auth.two_factor_confirmed' => true])
        ->from("http://{$host}/platform/identity/sessions")
        ->delete("http://{$host}/platform/identity/sessions/trusted-devices/{$device->uuid}")
        ->assertRedirect();

    expect($device->fresh()->revoked_at)->not->toBeNull();

    $foreignDevice = TrustedDevice::factory()->create([
        'user_id' => User::factory()->platformUser()->create()->id,
        'organization_id' => null,
    ]);

    test()->withServerVariables(['HTTP_HOST' => $host])
        ->actingAs($user)
        ->withSession(['auth.two_factor_confirmed' => true])
        ->delete("http://{$host}/platform/identity/sessions/trusted-devices/{$foreignDevice->uuid}")
        ->assertNotFound();
});

it('manages platform users for super admins and blocks billing operators', function (): void {
    $host = platformHost();
    $super = platformCoverageAdmin();
    $billing = createPlatformBillingUser();

    test()->withServerVariables(['HTTP_HOST' => $host])
        ->actingAs($super)
        ->withSession(['auth.two_factor_confirmed' => true])
        ->get("http://{$host}/platform/identity/platform-users")
        ->assertOk();

    test()->withServerVariables(['HTTP_HOST' => $host])
        ->actingAs($billing)
        ->withSession(['auth.two_factor_confirmed' => true])
        ->get("http://{$host}/platform/identity/platform-users")
        ->assertForbidden();

    test()->withServerVariables(['HTTP_HOST' => $host])
        ->actingAs($super)
        ->withSession(['auth.two_factor_confirmed' => true])
        ->post("http://{$host}/platform/identity/platform-users", [
            'name' => 'Support Operator',
            'email' => 'support-coverage@darsora.test',
            'role' => 'platform_support',
            'reason' => 'Onboarding support operator for coverage',
        ])
        ->assertRedirect(route('platform.identity.platform_users.index'));

    $created = User::query()->withoutGlobalScopes()->where('email', 'support-coverage@darsora.test')->firstOrFail();

    test()->withServerVariables(['HTTP_HOST' => $host])
        ->actingAs($super)
        ->withSession(['auth.two_factor_confirmed' => true])
        ->post("http://{$host}/platform/identity/platform-users", [
            'user_uuid' => $created->uuid,
            'name' => 'Support Lead',
            'email' => 'support-lead@darsora.test',
            'role' => 'platform_billing',
            'reason' => 'Promotion to billing queue operator',
        ])
        ->assertRedirect(route('platform.identity.platform_users.index'));

    test()->withServerVariables(['HTTP_HOST' => $host])
        ->actingAs($super)
        ->withSession(['auth.two_factor_confirmed' => true])
        ->post("http://{$host}/platform/identity/platform-users", [])
        ->assertSessionHasErrors(['name', 'email', 'role', 'reason']);
});

it('covers password reset screens and invalid tokens on the tenant host', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;

    $tenantUser = User::factory()->inOrganization($fixture->orgA)->create([
        'email' => 'tenant-reset-coverage@alpha.darsora.test',
    ]);

    test()->get("http://{$host}/password/forgot")->assertOk();

    test()->post("http://{$host}/password/forgot", [
        'identifier' => (string) $tenantUser->email,
    ])
        ->assertRedirect()
        ->assertSessionHas('status', __('identity::auth.password_reset.sent'));

    Mail::assertSent(PasswordResetMail::class);

    /** @var OrganizationPasswordBroker $broker */
    $broker = app(OrganizationPasswordBroker::class);
    $token = inTenant($fixture->orgA, static fn () => $broker->createToken($tenantUser, OtpChannel::Email));

    test()->get("http://{$host}/password/reset/{$token}")->assertOk();

    test()->get("http://{$host}/password/reset")
        ->assertRedirect(route('auth.password.request.show'));

    test()->get("http://{$host}/password/reset/bad-token-value")
        ->assertRedirect(route('auth.password.request.show'))
        ->assertSessionHasErrors('identifier');

    test()->post("http://{$host}/password/reset", [
        'token' => $token,
        'password' => 'Tenant-Reset-456!',
        'password_confirmation' => 'Tenant-Reset-456!',
    ])->assertRedirect();
});
