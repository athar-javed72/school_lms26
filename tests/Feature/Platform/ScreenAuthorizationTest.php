<?php

declare(strict_types=1);

use Laravel\Fortify\Fortify;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Models\PlatformUserRole;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;
use Tests\Support\TwoTenantFixture;

it('returns 403 for a platform screen without permission and 404 for another tenant branch', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    $platformHost = (string) config('darsora.hosts.platform');

    $support = platformRoleUser('platform_support');

    $this->actingAs($support)
        ->withSession(['auth.two_factor_confirmed' => true])
        ->get("http://{$platformHost}/platform/platform/plans")
        ->assertForbidden();

    $owner = actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);
    $this->actingAs($owner)
        ->withSession(['auth.two_factor_confirmed' => true])
        ->put("http://{$host}/app/organization/profile", [
            'legal_name' => 'Updated Legal',
            'display_name' => 'Updated Display',
            'timezone' => 'Asia/Karachi',
            'currency' => 'PKR',
            'default_locale' => 'en',
            'fiscal_year_start_month' => 7,
            'reason' => 'Corrected the registered name.',
        ])
        ->assertRedirect();

    assertAudited('organization.profile.updated', $fixture->orgA);

    $cashier = actingAsRole('cashier', $fixture->orgA, $fixture->tenantA['branch1']);
    $this->actingAs($cashier)
        ->withSession(['auth.two_factor_confirmed' => true])
        ->get("http://{$host}/app/organization/profile")
        ->assertForbidden();

    $this->actingAs($owner)
        ->withSession(['auth.two_factor_confirmed' => true])
        ->get("http://{$host}/app/organization/branches/{$fixture->tenantB['branch1']->uuid}/edit")
        ->assertNotFound();
});

function platformRoleUser(string $slug): User
{
    ensureIdentityPermissionsSynced();

    return Tenancy::bypass(static function () use ($slug): User {
        $role = Role::query()->withoutGlobalScopes()->where('slug', $slug)->firstOrFail();
        $encrypter = Fortify::currentEncrypter();
        $user = User::factory()->platformUser()->create([
            'must_change_password' => false,
            'two_factor_secret' => $encrypter->encrypt('test-two-factor-secret'),
            'two_factor_recovery_codes' => $encrypter->encrypt(json_encode(['RECOVERY-TEST-1'], JSON_THROW_ON_ERROR)),
            'two_factor_confirmed_at' => now(),
        ]);

        PlatformUserRole::query()->create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'assigned_by' => $user->id,
            'reason' => 'Authorization screen check',
            'created_at' => now(),
        ]);

        return $user;
    }, 'platform role user');
}
