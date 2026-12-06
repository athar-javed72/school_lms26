<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Actions\DeactivateUser;
use Modules\Identity\Actions\NotifyNewDeviceLogin;
use Modules\Identity\Actions\RevokePermissionOverride;
use Modules\Identity\Actions\RevokeRole;
use Modules\Identity\Actions\UpdateRolePermissions;
use Modules\Identity\Contracts\OtpDelivery;
use Modules\Identity\Enums\PermissionOverrideEffect;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\Permission;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\TrustedDevice;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserPermissionOverride;
use Modules\Identity\Models\UserRoleAssignment;
use Modules\Identity\Services\PermissionCache;
use Modules\Identity\Services\PermissionResolver;
use Modules\Identity\Services\SubsetRuleChecker;
use Tests\Support\ActsAsRole;
use Tests\Support\CaptureOtpDelivery;
use Tests\Support\TwoTenantFixture;

beforeEach(function (): void {
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-02 10:00:00', 'Asia/Karachi'));
    ensureIdentityPermissionsSynced();
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('revokes a role assignment ending today or yesterday and audits the change', function (): void {
    $fixture = TwoTenantFixture::create();
    $branch = $fixture->tenantA['branch1'];
    ActsAsRole::ensureTenantRbacReady($fixture->orgA);

    $staff = User::factory()->inOrganization($fixture->orgA)->create();

    $assignment = inTenant($fixture->orgA, static function () use ($staff, $branch): UserRoleAssignment {
        $role = Role::query()->where('slug', 'cashier')->firstOrFail();

        return UserRoleAssignment::query()->create([
            'user_id' => $staff->id,
            'role_id' => $role->id,
            'scope_type' => ScopeType::Branch,
            'scope_id' => $branch->id,
            'starts_on' => CarbonImmutable::today()->toDateString(),
            'assigned_by' => $staff->id,
            'reason' => 'Temporary cashier cover',
            'created_by' => $staff->id,
            'updated_by' => $staff->id,
        ]);
    });

    inTenant($fixture->orgA, static function () use ($staff, $assignment, $branch): void {
        expect(static fn () => app(RevokeRole::class)->execute($staff, $assignment, 'short'))
            ->toThrow(DomainRuleViolation::class);

        $other = User::factory()->inOrganization($staff->organization_id)->create();
        expect(static fn () => app(RevokeRole::class)->execute($other, $assignment, 'Wrong user for this assignment'))
            ->toThrow(DomainRuleViolation::class);

        $revoked = app(RevokeRole::class)->execute($staff, $assignment, 'Cashier cover finished for the week');
        expect($revoked->ends_on?->toDateString())->toBe(CarbonImmutable::today()->toDateString());
        assertAudited('identity.role_assignment.revoked', $revoked);

        $again = UserRoleAssignment::query()->create([
            'user_id' => $staff->id,
            'role_id' => $assignment->role_id,
            'scope_type' => ScopeType::Branch,
            'scope_id' => $branch->id,
            'starts_on' => CarbonImmutable::today()->toDateString(),
            'assigned_by' => $staff->id,
            'reason' => 'Second cover shift',
            'created_by' => $staff->id,
            'updated_by' => $staff->id,
        ]);

        $endedYesterday = app(RevokeRole::class)->execute(
            $staff,
            $again,
            'End the second cover as of yesterday',
            useYesterday: true,
        );
        expect($endedYesterday->ends_on?->toDateString())->toBe(CarbonImmutable::today()->subDay()->toDateString());
    });
});

it('deactivates staff users with audit and refuses inactive or last org owners', function (): void {
    $fixture = TwoTenantFixture::create();
    $branch = $fixture->tenantA['branch1'];
    $staff = User::factory()->inOrganization($fixture->orgA)->create(['status' => UserStatus::Active]);
    $owner = actingAsRole('org_owner', organization: $fixture->orgA, branch: $branch);

    inTenant($fixture->orgA, static function () use ($staff, $owner): void {
        expect(static fn () => app(DeactivateUser::class)->execute($staff, 'short'))
            ->toThrow(DomainRuleViolation::class);

        $deactivated = app(DeactivateUser::class)->execute($staff, 'Left the school after the term');
        expect($deactivated->status)->toBe(UserStatus::Inactive)
            ->and($deactivated->deactivated_at)->not->toBeNull();
        assertAudited('identity.user.deactivated', $deactivated);

        expect(static fn () => app(DeactivateUser::class)->execute($deactivated, 'Already inactive staff member'))
            ->toThrow(DomainRuleViolation::class);

        expect(static fn () => app(DeactivateUser::class)->execute($owner, 'Cannot deactivate the only owner'))
            ->toThrow(DomainRuleViolation::class);
    });
});

it('revokes permission overrides and refuses locked role permission updates', function (): void {
    $fixture = TwoTenantFixture::create();
    $branch = $fixture->tenantA['branch1'];
    $actor = actingAsRole('org_owner', organization: $fixture->orgA, branch: $branch);
    $staff = User::factory()->inOrganization($fixture->orgA)->create();
    $permission = Permission::query()->where('key', 'identity.user.view')->firstOrFail();

    $override = inTenant($fixture->orgA, static function () use ($staff, $permission, $branch): UserPermissionOverride {
        return UserPermissionOverride::query()->create([
            'user_id' => $staff->id,
            'permission_id' => $permission->id,
            'effect' => PermissionOverrideEffect::Grant,
            'scope_type' => ScopeType::Branch,
            'scope_id' => $branch->id,
            'visibility' => VisibilityLevel::Branch,
            'reason' => 'Temporary grant for revoke tests',
            'granted_by' => $staff->id,
            'created_by' => $staff->id,
            'updated_by' => $staff->id,
        ]);
    });

    inTenant($fixture->orgA, static function () use ($actor, $staff, $override, $fixture): void {
        $wrongTarget = User::factory()->inOrganization($fixture->orgA)->create();
        expect(static fn () => app(RevokePermissionOverride::class)->execute(
            $actor,
            $wrongTarget,
            $override,
            'Wrong target user for override',
        ))->toThrow(DomainRuleViolation::class);

        $revoked = app(RevokePermissionOverride::class)->execute(
            $actor,
            $staff,
            $override,
            'Temporary access no longer needed',
        );
        expect($revoked->revoked_at)->not->toBeNull();
        assertAudited('identity.permission_override.revoked', $revoked);

        $again = app(RevokePermissionOverride::class)->execute($actor, $staff, $revoked, 'Already revoked');
        expect($again->revoked_at?->equalTo($revoked->revoked_at))->toBeTrue();

        $locked = Role::query()->where('slug', 'org_owner')->firstOrFail();
        expect(static fn () => app(UpdateRolePermissions::class)->execute(
            $locked,
            [],
            'Attempt to edit a locked role',
        ))->toThrow(DomainRuleViolation::class);

        $cashier = Role::query()->where('slug', 'cashier')->firstOrFail();
        expect(static fn () => app(UpdateRolePermissions::class)->execute($cashier, [], 'short'))
            ->toThrow(DomainRuleViolation::class);
    });
});

it('notifies on new device logins across browser families and skips known devices', function (): void {
    $fixture = TwoTenantFixture::create();
    $staff = User::factory()->inOrganization($fixture->orgA)->create([
        'email' => 'device-notice@alpha.darsora.test',
    ]);

    $capture = new CaptureOtpDelivery;
    $this->app->instance(OtpDelivery::class, $capture);

    $agents = [
        'Mozilla/5.0 Chrome/120.0',
        'Mozilla/5.0 Firefox/120.0',
        'Mozilla/5.0 Version/17.0 Safari/605.1.15',
        'Mozilla/5.0 Edg/120.0',
        'UnknownAgent/1.0',
    ];

    foreach ($agents as $index => $agent) {
        $request = Request::create('/login', 'POST', server: ['HTTP_USER_AGENT' => $agent]);
        $request->setLaravelSession(app('session')->driver());
        app(NotifyNewDeviceLogin::class)->execute($request, $staff, 'token-device-'.$index);
    }

    expect($capture->sent)->toHaveCount(5);

    $request = Request::create('/login', 'POST', server: ['HTTP_USER_AGENT' => 'Mozilla/5.0 Chrome/120.0']);
    $request->setLaravelSession(app('session')->driver());
    app(NotifyNewDeviceLogin::class)->execute($request, $staff, 'token-known');
    $fingerprint = (string) $request->session()->get('auth.device_fingerprint');

    inTenant($fixture->orgA, static function () use ($staff, $fingerprint): void {
        TrustedDevice::query()->create([
            'user_id' => $staff->id,
            'fingerprint_hash' => $fingerprint,
            'device_name' => 'Chrome',
            'platform' => 'windows',
            'registered_at' => CarbonImmutable::now(),
        ]);
    });

    $before = count($capture->sent);
    app(NotifyNewDeviceLogin::class)->execute($request, $staff, 'token-known');
    expect(count($capture->sent))->toBe($before);

    $noEmail = User::factory()->inOrganization($fixture->orgA)->create(['email' => null]);
    app(NotifyNewDeviceLogin::class)->execute($request, $noEmail, 'token-no-email');
    expect(count($capture->sent))->toBe($before);
});

it('covers remaining SubsetRuleChecker edges for principal and overlap ignore', function (): void {
    $fixture = TwoTenantFixture::create();
    $branch = $fixture->tenantA['branch1'];
    $institution = $fixture->tenantA['institution'];
    $checker = app(SubsetRuleChecker::class);
    $resolver = app(PermissionResolver::class);

    $principal = actingAsRole('principal', organization: $fixture->orgA, branch: $branch);

    inTenant($fixture->orgA, static function () use ($checker, $principal, $branch, $institution, $fixture): void {
        $permission = Permission::query()->where('key', 'identity.user.view')->firstOrFail();

        expect(static fn () => $checker->assertCanGrantOverride(
            actor: $principal,
            permission: $permission,
            scopeType: ScopeType::Organization,
            scopeId: null,
            visibility: VisibilityLevel::Organization,
        ))->toThrow(DomainRuleViolation::class);

        expect(static fn () => $checker->assertAssignerScope($principal, ScopeType::Institution, null))
            ->toThrow(DomainRuleViolation::class);

        $role = Role::query()->where('slug', 'cashier')->firstOrFail();
        $staff = User::factory()->inOrganization($fixture->orgA)->create();
        $existing = UserRoleAssignment::query()->create([
            'user_id' => $staff->id,
            'role_id' => $role->id,
            'scope_type' => ScopeType::Organization,
            'scope_id' => null,
            'starts_on' => CarbonImmutable::today()->toDateString(),
            'ends_on' => CarbonImmutable::today()->addDays(5)->toDateString(),
            'assigned_by' => $staff->id,
            'reason' => 'Org scoped cashier window',
            'created_by' => $staff->id,
            'updated_by' => $staff->id,
        ]);

        $checker->assertNoOverlappingAssignment(
            organizationId: (int) $fixture->orgA->id,
            userId: (int) $staff->id,
            roleId: (int) $role->id,
            scopeType: ScopeType::Organization,
            scopeId: null,
            startsOn: CarbonImmutable::today(),
            endsOn: CarbonImmutable::today()->addDays(5),
            ignoreAssignmentId: (int) $existing->id,
        );

        $owner = actingAsRole('org_owner', organization: $fixture->orgA, branch: $branch);
        $cashierAssignment = UserRoleAssignment::query()
            ->where('user_id', $staff->id)
            ->where('role_id', $role->id)
            ->firstOrFail();
        $checker->assertNotLastOrgOwner($owner, $cashierAssignment);

        $role->loadMissing('rolePermissions.permission');
        $checker->assertCanAssignRole(
            actor: $owner,
            role: $role,
            scopeType: ScopeType::Institution,
            scopeId: $institution->id,
            assignmentVisibility: VisibilityLevel::Branch,
            startsOn: CarbonImmutable::today(),
        );
    });

    Tenancy::forget();
    $platformish = User::factory()->platformUser()->create();
    expect($platformish->organization_id)->toBeNull();
    app(SubsetRuleChecker::class)->assertAssignerScope($platformish, ScopeType::Organization, null);

    $cashier = actingAsRole('cashier', organization: $fixture->orgA, branch: $branch);
    expect($resolver->hasSensitivePermission($cashier))->toBeFalse()
        ->and($resolver->bumpUserVersion((int) $cashier->id))->toBeGreaterThan(0)
        ->and($resolver->bumpOrgRoleVersion())->toBeGreaterThan(0);

    app(PermissionCache::class)->bumpUserVersion((int) $cashier->id);
});
