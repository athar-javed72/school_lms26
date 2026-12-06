<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;
use Modules\Core\Enums\Portal;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Identity\Contracts\OtpDelivery;
use Modules\Identity\Enums\OtpPurpose;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\Permission;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\TrustedDevice;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserRoleAssignment;
use Modules\Identity\Services\OtpService;
use PragmaRX\Google2FA\Google2FA;
use Tests\Support\ActsAsRole;
use Tests\Support\CaptureOtpDelivery;
use Tests\Support\TwoTenantFixture;

beforeEach(function (): void {
    ensureIdentityPermissionsSynced();
    $this->captureOtp = new CaptureOtpDelivery;
    $this->app->instance(OtpDelivery::class, $this->captureOtp);
});

it('lists users with filters and supports create show sessions and staff updates', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    $branch1 = $fixture->tenantA['branch1'];
    $branch2 = $fixture->tenantA['branch2'];
    ActsAsRole::ensureTenantRbacReady($fixture->orgA);

    $cashierRole = inTenant($fixture->orgA, static fn () => Role::query()->where('slug', 'cashier')->firstOrFail());

    $staff = User::factory()->inOrganization($fixture->orgA)->create([
        'name' => 'Filterable Staff',
        'email' => 'filterable@alpha.darsora.test',
        'status' => UserStatus::Active,
        'preferred_branch_id' => $branch1->id,
        'preferred_portal' => Portal::App,
    ]);

    inTenant($fixture->orgA, static function () use ($staff, $cashierRole, $branch1): void {
        UserRoleAssignment::query()->create([
            'user_id' => $staff->id,
            'role_id' => $cashierRole->id,
            'scope_type' => ScopeType::Branch,
            'scope_id' => $branch1->id,
            'starts_on' => CarbonImmutable::today()->toDateString(),
            'assigned_by' => $staff->id,
            'reason' => 'Filter test assignment',
            'created_by' => $staff->id,
            'updated_by' => $staff->id,
        ]);
    });

    $admin = actingAsRole('org_admin', organization: $fixture->orgA, branch: $branch1);

    test()->get("http://{$host}/app/identity/users?".http_build_query([
        'search' => 'Filterable',
        'status' => UserStatus::Active->value,
        'role_uuid' => $cashierRole->uuid,
        'branch_uuid' => $branch1->uuid,
        'portal' => Portal::App->value,
    ]))->assertOk();

    test()->get("http://{$host}/app/identity/users/create")->assertOk();

    test()->post("http://{$host}/app/identity/users", [
        'name' => 'HTTP Created Staff',
        'locale' => 'en',
        'email' => 'http-created@alpha.darsora.test',
        'preferred_branch_uuid' => $branch2->uuid,
        'send_invite' => true,
        'mobile' => '+92 300 111 2233',
    ])->assertRedirect();

    $created = User::query()->where('email', 'http-created@alpha.darsora.test')->firstOrFail();
    expect($created->mobile_e164)->toBe('+923001112233');

    $sessionId = Str::random(40);
    DB::table('sessions')->insert([
        'id' => $sessionId,
        'organization_id' => $fixture->orgA->id,
        'user_id' => $staff->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'Pest',
        'payload' => base64_encode(serialize([])),
        'last_activity' => now()->timestamp,
    ]);

    test()->get("http://{$host}/app/identity/users/{$staff->uuid}?tab=sessions")->assertOk();

    test()->get("http://{$host}/app/identity/users/{$staff->uuid}/edit")->assertOk();

    test()->put("http://{$host}/app/identity/users/{$staff->uuid}", [
        'name' => 'Renamed Staff',
        'locale' => 'ur',
        'preferred_branch_uuid' => $branch2->uuid,
        'reason' => 'Branch move for staff reassignment',
    ])->assertRedirect();

    expect($staff->fresh()->name)->toBe('Renamed Staff');

    test()->post("http://{$host}/app/identity/users", [])
        ->assertSessionHasErrors(['name', 'locale']);
});

it('stores updates validates destroys roles and removes permissions', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    $branch = $fixture->tenantA['branch1'];
    ActsAsRole::ensureTenantRbacReady($fixture->orgA);
    actingAsRole('org_owner', organization: $fixture->orgA, branch: $branch);

    $template = Role::query()->where('slug', 'cashier')->firstOrFail();

    test()->get("http://{$host}/app/identity/roles/create")->assertOk();

    test()->post("http://{$host}/app/identity/roles", [
        'name' => 'HTTP Custom Role',
        'portal' => Portal::App->value,
        'default_visibility' => VisibilityLevel::Branch->value,
        'template_role_uuid' => $template->uuid,
        'description' => 'Front desk custom role',
    ])->assertRedirect();

    $role = Role::query()->where('slug', 'http_custom_role')->firstOrFail();

    test()->get("http://{$host}/app/identity/roles/{$role->uuid}/edit")->assertOk();

    $permission = Permission::query()->where('portal', Portal::App)->where('is_deprecated', false)->firstOrFail();

    test()->put("http://{$host}/app/identity/roles/{$role->uuid}", [
        'permissions' => [
            $permission->id => VisibilityLevel::Organization->value,
        ],
        'reason' => 'Customize permissions via HTTP',
    ])->assertRedirect();

    test()->put("http://{$host}/app/identity/roles/{$role->uuid}", [
        'permissions' => [
            $permission->id => '',
        ],
        'reason' => 'Remove permission via HTTP',
    ])->assertRedirect();

    expect($role->fresh()->rolePermissions()->where('permission_id', $permission->id)->exists())->toBeFalse();

    test()->put("http://{$host}/app/identity/roles/{$role->uuid}", [
        'permissions' => [],
        'reason' => 'short',
    ])->assertSessionHasErrors('reason');

    test()->delete("http://{$host}/app/identity/roles/{$role->uuid}")
        ->assertRedirect(route('app.identity.roles.index'));
});

it('walks app two-factor setup trusted devices sessions and user manage actions', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    $branch = $fixture->tenantA['branch1'];
    ActsAsRole::ensureTenantRbacReady($fixture->orgA);

    $owner = User::factory()->inOrganization($fixture->orgA)->create();
    inTenant($fixture->orgA, static function () use ($owner): void {
        $role = Role::query()->where('slug', 'org_owner')->firstOrFail();
        UserRoleAssignment::query()->create([
            'user_id' => $owner->id,
            'role_id' => $role->id,
            'scope_type' => ScopeType::Organization,
            'scope_id' => null,
            'starts_on' => CarbonImmutable::today()->toDateString(),
            'assigned_by' => $owner->id,
            'reason' => '2FA HTTP setup',
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
        ]);
    });
    $owner->forceFill([
        'preferred_branch_id' => $branch->id,
        'two_factor_secret' => null,
        'two_factor_recovery_codes' => null,
        'two_factor_confirmed_at' => null,
        'must_change_password' => false,
    ])->save();

    test()->actingAs($owner)
        ->get("http://{$host}/app/identity/two-factor")
        ->assertOk();

    $owner = $owner->fresh();
    expect($owner->two_factor_secret)->not->toBeNull();

    test()->actingAs($owner)
        ->post("http://{$host}/app/identity/two-factor/enable", [])
        ->assertRedirect(route('app.identity.two_factor.edit', ['step' => 2]));

    $secret = decrypt((string) $owner->fresh()->two_factor_secret);
    $code = app(Google2FA::class)->getCurrentOtp($secret);

    test()->actingAs($owner->fresh())
        ->post("http://{$host}/app/identity/two-factor/confirm", ['code' => $code])
        ->assertRedirect(route('app.identity.two_factor.edit', ['step' => 3]));

    $confirmed = $owner->fresh();
    test()->actingAs($confirmed)
        ->withSession(['auth.two_factor_confirmed' => true])
        ->post("http://{$host}/app/identity/two-factor/recovery", [])
        ->assertRedirect(route('app.identity.two_factor.edit', ['step' => 3]));

    $itAdmin = actingAsRole('it_admin', organization: $fixture->orgA, branch: $branch);

    $device = TrustedDevice::factory()->create([
        'user_id' => $itAdmin->id,
        'organization_id' => $fixture->orgA->id,
    ]);

    test()->get("http://{$host}/app/identity/trusted-devices")->assertOk();

    test()->from("http://{$host}/app/identity/trusted-devices")
        ->delete("http://{$host}/app/identity/trusted-devices/{$device->uuid}", [
            'reason' => 'Revoked during trusted device cleanup',
        ])
        ->assertRedirect();

    $foreignSession = Str::random(40);
    DB::table('sessions')->insert([
        'id' => $foreignSession,
        'organization_id' => $fixture->orgA->id,
        'user_id' => $itAdmin->id,
        'ip_address' => '10.0.0.2',
        'user_agent' => 'OtherBrowser',
        'payload' => base64_encode(serialize([])),
        'last_activity' => now()->timestamp,
    ]);

    test()->get("http://{$host}/app/identity/sessions")->assertOk();

    test()->from("http://{$host}/app/identity/sessions")
        ->delete("http://{$host}/app/identity/sessions/{$foreignSession}")
        ->assertRedirect();

    $target = User::factory()->inOrganization($fixture->orgA)->locked()->create();
    $manageAdmin = actingAsRole('org_admin', organization: $fixture->orgA, branch: $branch);

    test()->from("http://{$host}/app/identity/users/{$target->uuid}")
        ->post("http://{$host}/app/identity/users/{$target->uuid}/manage", [
            'action' => 'unlock',
        ])
        ->assertRedirect();

    test()->from("http://{$host}/app/identity/users/{$target->uuid}")
        ->post("http://{$host}/app/identity/users/{$target->uuid}/manage", [
            'action' => 'force_password',
        ])
        ->assertRedirect();

    $encrypter = Fortify::currentEncrypter();
    $target->forceFill([
        'two_factor_secret' => $encrypter->encrypt('x'),
        'two_factor_recovery_codes' => $encrypter->encrypt(json_encode(['X'], JSON_THROW_ON_ERROR)),
        'two_factor_confirmed_at' => now(),
    ])->save();

    test()->from("http://{$host}/app/identity/users/{$target->uuid}")
        ->post("http://{$host}/app/identity/users/{$target->uuid}/manage", [
            'action' => 'reset_two_factor',
            'reason' => 'Admin reset after device loss',
        ])
        ->assertRedirect();

    test()->from("http://{$host}/app/identity/users/{$target->uuid}")
        ->post("http://{$host}/app/identity/users/{$target->uuid}/deactivate", [
            'reason' => 'Leaving organization after resignation',
        ])
        ->assertRedirect(route('app.identity.users.index'));
});

it('activates a tenant user through the OTP verify form with login_after', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;

    $user = User::factory()->inOrganization($fixture->orgA)->create([
        'email' => 'activate-http@alpha.darsora.test',
        'must_change_password' => true,
        'password' => 'temporary',
    ]);

    inTenant($fixture->orgA, static function () use ($user): void {
        $otp = app(OtpService::class);
        $otp->issue((string) $user->email, OtpPurpose::Activation, $user);
    });

    $code = $this->captureOtp->lastCode;
    expect($code)->not->toBeNull();

    test()->post("http://{$host}/otp/verify", [
        'destination' => (string) $user->email,
        'code' => (string) $code,
        'password' => 'Activation-HTTP-12!',
        'password_confirmation' => 'Activation-HTTP-12!',
        'login_after' => true,
    ])->assertRedirect();

    expect($user->fresh()->must_change_password)->toBeFalse()
        ->and($user->fresh()->email_verified_at)->not->toBeNull();
});
