<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Fortify;
use Modules\Core\Enums\Portal;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Http\Middleware\SetBranchContext;
use Modules\Core\Services\ImpersonationGuard;
use Modules\Core\Tenancy\TenantContext;
use Modules\Identity\Actions\CreateCustomRole;
use Modules\Identity\Actions\DeleteRole;
use Modules\Identity\Actions\ResetRoleToTemplate;
use Modules\Identity\Actions\ResetTwoFactor;
use Modules\Identity\Actions\RevokeTrustedDevice;
use Modules\Identity\Actions\SavePlatformUser;
use Modules\Identity\Actions\UpdateRolePermissions;
use Modules\Identity\Actions\UpdateUser;
use Modules\Identity\Models\Permission;
use Modules\Identity\Models\PlatformUserRole;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\TrustedDevice;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserRoleAssignment;
use Tests\Support\ActsAsRole;
use Tests\Support\TwoTenantFixture;

beforeEach(function (): void {
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-02 10:00:00', 'Asia/Karachi'));
    ensureIdentityPermissionsSynced();
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('creates custom roles from templates with unique slugs and audits the change', function (): void {
    $fixture = TwoTenantFixture::create();
    ActsAsRole::ensureTenantRbacReady($fixture->orgA);

    inTenant($fixture->orgA, static function (): void {
        $template = Role::query()->where('slug', 'cashier')->firstOrFail();
        $first = app(CreateCustomRole::class)->execute('Front Desk', template: $template);
        $second = app(CreateCustomRole::class)->execute('Front Desk');

        expect($first->is_customized)->toBeTrue()
            ->and($first->slug)->toBe('front_desk')
            ->and($first->template_slug)->toBe('cashier')
            ->and($second->slug)->toBe('front_desk_1');

        assertAudited('identity.role.created', $first);
    });
});

it('updates and deletes custom roles with domain validation', function (): void {
    $fixture = TwoTenantFixture::create();
    $branch = $fixture->tenantA['branch1'];
    ActsAsRole::ensureTenantRbacReady($fixture->orgA);

    inTenant($fixture->orgA, static function () use ($fixture, $branch): void {
        $custom = app(CreateCustomRole::class)->execute('Temporary Role');
        app(DeleteRole::class)->execute($custom, 'No longer needed');

        expect(Role::query()->whereKey($custom->id)->exists())->toBeFalse();

        $locked = Role::query()->where('slug', 'org_owner')->firstOrFail();
        expect(static fn () => app(DeleteRole::class)->execute($locked))
            ->toThrow(DomainRuleViolation::class, __('identity::errors.locked_role'));

        $withAssignment = app(CreateCustomRole::class)->execute('Assigned Role');
        $user = User::factory()->inOrganization($fixture->orgA)->create();
        UserRoleAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => $withAssignment->id,
            'scope_type' => ScopeType::Branch,
            'scope_id' => $branch->id,
            'starts_on' => CarbonImmutable::today()->toDateString(),
            'assigned_by' => $user->id,
            'reason' => 'Active holder',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        expect(static fn () => app(DeleteRole::class)->execute($withAssignment))
            ->toThrow(DomainRuleViolation::class, __('identity::errors.role_has_assignments'));
    });
});

it('resets customized roles to their template and enforces reason length', function (): void {
    $fixture = TwoTenantFixture::create();
    ActsAsRole::ensureTenantRbacReady($fixture->orgA);

    inTenant($fixture->orgA, static function (): void {
        $role = Role::query()->where('slug', 'cashier')->firstOrFail();
        $permission = Permission::query()->where('portal', Portal::App)->where('is_deprecated', false)->firstOrFail();

        app(UpdateRolePermissions::class)->execute($role, [
            $permission->id => VisibilityLevel::Organization,
        ], 'Customize for reset test');

        expect($role->fresh()->is_customized)->toBeTrue();

        expect(static fn () => app(ResetRoleToTemplate::class)->execute($role, 'short'))
            ->toThrow(DomainRuleViolation::class, __('identity::errors.reason_required'));

        $reset = app(ResetRoleToTemplate::class)->execute($role, 'Restore cashier defaults after customization');
        expect($reset->is_customized)->toBeFalse();

        assertAudited('identity.role.template_reset', $reset);
    });
});

it('creates and updates platform users with allowed roles only', function (): void {
    $actor = platformSuperAdmin();

    $created = app(SavePlatformUser::class)->execute(
        user: null,
        actorId: (int) $actor->id,
        name: 'Billing Contact',
        email: 'billing-contact@darsora.test',
        roleSlug: 'platform_billing',
        reason: 'Billing operator onboarding',
    );

    expect($created->isPlatformUser())->toBeTrue()
        ->and($created->email)->toBe('billing-contact@darsora.test');

    $assignment = PlatformUserRole::query()->where('user_id', $created->id)->whereNull('revoked_at')->first();
    expect($assignment)->not->toBeNull();

    assertAudited('identity.platform_user.created', $created);

    $updated = app(SavePlatformUser::class)->execute(
        user: $created,
        actorId: (int) $actor->id,
        name: 'Billing Lead',
        email: 'billing-lead@darsora.test',
        roleSlug: 'platform_support',
        reason: 'Role change for support queue',
    );

    expect($updated->name)->toBe('Billing Lead');
    assertAudited('identity.platform_user.updated', $updated);

    expect(static fn () => app(SavePlatformUser::class)->execute(
        user: null,
        actorId: (int) $actor->id,
        name: 'Invalid',
        email: 'invalid-role@darsora.test',
        roleSlug: 'cashier',
        reason: 'Should fail role check',
    ))->toThrow(DomainRuleViolation::class, __('identity::errors.platform_role_invalid'));
});

it('updates tenant users and requires reasons when touching protected org owners', function (): void {
    $fixture = TwoTenantFixture::create();
    $branch = $fixture->tenantA['branch1'];
    $owner = actingAsRole('org_owner', organization: $fixture->orgA, branch: $branch);
    $staff = User::factory()->inOrganization($fixture->orgA)->create([
        'name' => 'Baseline Staff',
        'email' => 'staff@alpha.darsora.test',
    ]);

    inTenant($fixture->orgA, static function () use ($owner, $staff, $branch): void {
        $updatedStaff = app(UpdateUser::class)->execute($staff, [
            'name' => 'Renamed Staff',
            'locale' => 'ur',
            'preferred_branch_id' => $branch->id,
        ]);

        expect($updatedStaff->name)->toBe('Renamed Staff')
            ->and($updatedStaff->locale)->toBe('ur')
            ->and($updatedStaff->preferred_branch_id)->toBe($branch->id);

        assertAudited('identity.user.updated', $updatedStaff);

        expect(static fn () => app(UpdateUser::class)->execute($owner, [
            'email' => 'new-owner@alpha.darsora.test',
        ]))->toThrow(DomainRuleViolation::class, __('identity::errors.protected_user_reason'));

        $updatedOwner = app(UpdateUser::class)->execute($owner, [
            'email' => 'owner-updated@alpha.darsora.test',
            'mobile' => '+923001234567',
        ], 'Owner contact refresh for audit');

        expect($updatedOwner->email)->toBe('owner-updated@alpha.darsora.test')
            ->and($updatedOwner->mobile_e164)->toBe('+923001234567');
    });
});

it('resets two-factor credentials when not impersonating and enforces reasons', function (): void {
    $fixture = TwoTenantFixture::create();
    $user = User::factory()->inOrganization($fixture->orgA)->create();
    $encrypter = Fortify::currentEncrypter();
    $user->forceFill([
        'two_factor_secret' => $encrypter->encrypt('secret'),
        'two_factor_recovery_codes' => $encrypter->encrypt(json_encode(['R1'], JSON_THROW_ON_ERROR)),
        'two_factor_confirmed_at' => now(),
    ])->save();

    expect(static fn () => app(ResetTwoFactor::class)->execute($user, 'short'))
        ->toThrow(DomainRuleViolation::class, __('identity::errors.reason_required'));

    $reset = app(ResetTwoFactor::class)->execute($user, 'Device lost reset request');
    expect($reset->two_factor_confirmed_at)->toBeNull()
        ->and($reset->two_factor_secret)->toBeNull();

    assertAudited('identity.user.two_factor_reset', $reset);

    /** @var TenantContext $context */
    $context = app(TenantContext::class);
    $context->impersonatorId = 99;

    expect(static fn () => app(ResetTwoFactor::class)->execute($user, 'Impersonation blocked'))
        ->toThrow(DomainRuleViolation::class, __('core::errors.impersonation_security_blocked'));

    $context->impersonatorId = null;
    expect(app(ImpersonationGuard::class)->isImpersonating())->toBeFalse();
});

it('revokes trusted devices idempotently', function (): void {
    $fixture = TwoTenantFixture::create();
    $user = User::factory()->inOrganization($fixture->orgA)->create();

    $device = TrustedDevice::factory()->create([
        'user_id' => $user->id,
        'organization_id' => $fixture->orgA->id,
    ]);

    $revoked = app(RevokeTrustedDevice::class)->execute($device, (int) $user->id);
    expect($revoked->revoked_at)->not->toBeNull()
        ->and($revoked->revoked_by)->toBe($user->id);

    $again = app(RevokeTrustedDevice::class)->execute($revoked);
    expect($again->revoked_at?->equalTo($revoked->revoked_at))->toBeTrue();
});

it('switches branch context and regenerates the session', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    $branch1 = $fixture->tenantA['branch1'];
    $branch2 = $fixture->tenantA['branch2'];
    $user = actingAsRole('org_owner', organization: $fixture->orgA, branch: $branch1);

    $before = session()->getId();

    $this->actingAs($user)
        ->post("http://{$host}/app/identity/context/switch", [
            'active_branch_uuid' => $branch2->uuid,
        ])
        ->assertRedirect();

    expect(session()->getId())->not->toBe($before)
        ->and(session(SetBranchContext::SESSION_ACTIVE_BRANCH))->toBe($branch2->id);

    $this->actingAs($user)
        ->post("http://{$host}/app/identity/context/switch", [
            'all_branches' => true,
        ])
        ->assertRedirect();

    expect(session(SetBranchContext::SESSION_ALL_BRANCHES))->toBeTrue()
        ->and(session()->has(SetBranchContext::SESSION_ACTIVE_BRANCH))->toBeFalse();
});
