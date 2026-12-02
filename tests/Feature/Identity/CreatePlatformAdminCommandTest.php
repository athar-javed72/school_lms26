<?php

declare(strict_types=1);

use Modules\Identity\Models\PlatformUserRole;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;

beforeEach(function (): void {
    ensureIdentityPermissionsSynced();
});

it('creates the first platform admin with must_change_password set', function (): void {
    $this->artisan('identity:create-platform-admin')
        ->expectsQuestion('Full name', 'Platform Operator')
        ->expectsQuestion('Email', 'ops-admin@darsora.test')
        ->expectsQuestion('Mobile (E.164 or local)', '+923001112233')
        ->expectsConfirmation('Generate a random password and force change on first login?', 'yes')
        ->assertSuccessful();

    $user = User::query()->withoutGlobalScopes()->where('email', 'ops-admin@darsora.test')->first();

    expect($user)->not->toBeNull()
        ->and($user->must_change_password)->toBeTrue()
        ->and($user->isPlatformUser())->toBeTrue();

    $role = Role::query()->withoutGlobalScopes()->where('slug', 'platform_super_admin')->firstOrFail();
    expect(PlatformUserRole::query()->where('user_id', $user->id)->where('role_id', $role->id)->exists())->toBeTrue();
});

it('refuses a second super admin without the additional flag', function (): void {
    $this->artisan('identity:create-platform-admin')
        ->expectsQuestion('Full name', 'First Admin')
        ->expectsQuestion('Email', 'first-admin@darsora.test')
        ->expectsQuestion('Mobile (E.164 or local)', '+923001113344')
        ->expectsConfirmation('Generate a random password and force change on first login?', 'yes')
        ->assertSuccessful();

    $this->artisan('identity:create-platform-admin')
        ->assertFailed();
});

it('allows another super admin when additional is passed', function (): void {
    $this->artisan('identity:create-platform-admin')
        ->expectsQuestion('Full name', 'Primary Admin')
        ->expectsQuestion('Email', 'primary-admin@darsora.test')
        ->expectsQuestion('Mobile (E.164 or local)', '+923001115566')
        ->expectsConfirmation('Generate a random password and force change on first login?', 'yes')
        ->assertSuccessful();

    $this->artisan('identity:create-platform-admin', ['--additional' => true])
        ->expectsQuestion('Full name', 'Additional Admin')
        ->expectsQuestion('Email', 'additional-admin@darsora.test')
        ->expectsQuestion('Mobile (E.164 or local)', '+923001116677')
        ->expectsConfirmation('Generate a random password and force change on first login?', 'yes')
        ->assertSuccessful();

    expect(User::query()->withoutGlobalScopes()->where('email', 'additional-admin@darsora.test')->exists())->toBeTrue();
});
