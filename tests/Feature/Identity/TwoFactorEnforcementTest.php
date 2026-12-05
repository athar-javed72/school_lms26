<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Hash;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Modules\Identity\Models\PlatformUserRole;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;
use Tests\Support\TwoTenantFixture;

beforeEach(function (): void {
    ensureIdentityPermissionsSynced();
});

it('redirects sensitive-permission holders without confirmed two-factor to setup', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;

    $user = actingAsRole('org_owner', organization: $fixture->orgA, branch: $fixture->tenantA['branch1']);
    $user->forceFill([
        'two_factor_secret' => null,
        'two_factor_recovery_codes' => null,
        'two_factor_confirmed_at' => null,
    ])->save();

    $this->flushSession();
    $this->get("http://{$host}/login");
    postLogin($this, $host, (string) $user->email)
        ->assertRedirect();

    $this->get("http://{$host}/app/identity/profile")
        ->assertRedirect(route('app.identity.two_factor.edit'));
});

it('allows platform users with must_change_password to submit the password update form', function (): void {
    $platformHost = (string) config('darsora.hosts.platform');
    $user = User::factory()->platformUser()->create([
        'email' => 'must-change@darsora.test',
        'password' => Hash::make('Password123!'),
        'must_change_password' => true,
        'two_factor_secret' => null,
        'two_factor_recovery_codes' => null,
        'two_factor_confirmed_at' => null,
    ]);

    $role = Role::query()->withoutGlobalScopes()->where('slug', 'platform_super_admin')->firstOrFail();
    PlatformUserRole::query()->create([
        'user_id' => $user->id,
        'role_id' => $role->id,
        'assigned_by' => $user->id,
        'reason' => 'must change password test',
        'created_at' => now(),
    ]);

    $authUser = User::query()->withoutGlobalScopes()->findOrFail($user->id);

    $this->withServerVariables(['HTTP_HOST' => $platformHost])
        ->actingAs($authUser)
        ->put('http://'.$platformHost.'/platform/identity/password', [
            'current_password' => 'Password123!',
            'password' => 'BrandNew-Local-456!',
            'password_confirmation' => 'BrandNew-Local-456!',
        ])
        ->assertRedirect(route('platform.identity.two_factor.edit'));

    $authUser->refresh();
    expect($authUser->must_change_password)->toBeFalse()
        ->and(Hash::check('BrandNew-Local-456!', $authUser->password))->toBeTrue();
});

it('always challenges platform users until two-factor is confirmed', function (): void {
    $platformHost = (string) config('darsora.hosts.platform');
    $user = User::factory()->platformUser()->create([
        'email' => '2fa-platform@darsora.test',
        'password' => Hash::make('Password123!'),
        'two_factor_secret' => encrypt(app(TwoFactorAuthenticationProvider::class)->generateSecretKey()),
        'two_factor_recovery_codes' => encrypt(json_encode(['RECOVERY0001'], JSON_THROW_ON_ERROR)),
        'two_factor_confirmed_at' => now(),
    ]);

    $role = Role::query()->withoutGlobalScopes()->where('slug', 'platform_super_admin')->firstOrFail();
    PlatformUserRole::query()->create([
        'user_id' => $user->id,
        'role_id' => $role->id,
        'assigned_by' => $user->id,
        'reason' => '2FA platform test',
        'created_at' => now(),
    ]);

    $platformHost = (string) config('darsora.hosts.platform');
    $authUser = User::query()->withoutGlobalScopes()->findOrFail($user->id);

    $this->withServerVariables(['HTTP_HOST' => $platformHost])
        ->actingAs($authUser)
        ->get('http://'.$platformHost.'/platform/identity/profile')
        ->assertRedirect('http://'.$platformHost.'/two-factor-challenge');
});

it('accepts a recovery code only once', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;

    $user = actingAsRole('org_owner', organization: $fixture->orgA, branch: $fixture->tenantA['branch1']);
    $user->forceFill([
        'two_factor_secret' => encrypt(app(TwoFactorAuthenticationProvider::class)->generateSecretKey()),
        'two_factor_recovery_codes' => encrypt(json_encode(['ABCD-EFGH-IJKL'], JSON_THROW_ON_ERROR)),
        'two_factor_confirmed_at' => now(),
    ])->save();

    $authUser = User::query()->withoutGlobalScopes()->findOrFail($user->id);

    $this->actingAs($authUser)
        ->withSession(['auth.two_factor_confirmed' => false])
        ->post("http://{$host}/two-factor-challenge", [
            'recovery_code' => 'ABCD-EFGH-IJKL',
        ])->assertRedirect();

    $this->actingAs($authUser->fresh())
        ->withSession(['auth.two_factor_confirmed' => true])
        ->get("http://{$host}/app/identity/profile")
        ->assertOk();

    $this->actingAs($authUser->fresh())
        ->withSession(['auth.two_factor_confirmed' => false])
        ->post("http://{$host}/two-factor-challenge", [
            'recovery_code' => 'ABCD-EFGH-IJKL',
        ])->assertSessionHasErrors(['code']);
});
