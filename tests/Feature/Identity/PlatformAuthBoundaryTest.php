<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Modules\Identity\Models\PlatformUserRole;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;
use Modules\Identity\Services\Fortify\AuthenticateUser;
use Tests\Support\TwoTenantFixture;

beforeEach(function (): void {
    ensureIdentityPermissionsSynced();
});

it('refuses platform users on a tenant host', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;

    $platformUser = User::factory()->platformUser()->create([
        'email' => 'platform.only@darsora.test',
        'password' => Hash::make('Password123!'),
    ]);

    $superAdmin = Role::query()->withoutGlobalScopes()->where('slug', 'platform_super_admin')->first()
        ?? throw new RuntimeException('Run identity:sync-permissions before platform auth tests.');
    PlatformUserRole::query()->create([
        'user_id' => $platformUser->id,
        'role_id' => $superAdmin->id,
        'assigned_by' => $platformUser->id,
        'reason' => 'Test platform admin',
        'created_at' => now(),
    ]);

    $this->get("http://{$host}/login");
    postLogin($this, $host, (string) $platformUser->email)
        ->assertSessionHasErrors(['identifier' => __('identity::auth.failed')]);

    expect(auth()->check())->toBeFalse();
});

it('refuses tenant users on the platform host', function (): void {
    $fixture = TwoTenantFixture::create();
    $platformHost = (string) config('darsora.hosts.platform');

    $tenantUser = User::factory()->inOrganization($fixture->orgA)->create([
        'email' => 'tenant-only-'.uniqid().'@alpha.darsora.test',
    ]);

    $request = Request::create(
        "http://{$platformHost}/login",
        'POST',
        [
            'identifier' => (string) $tenantUser->email,
            'password' => 'Password123!',
        ],
        server: ['HTTP_HOST' => $platformHost],
    );

    app()->instance('request', $request);

    expect(app(AuthenticateUser::class)($request))->toBeNull();
});
