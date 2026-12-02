<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Modules\Core\Enums\Portal;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Tenancy\Tenancy;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Identity\Actions\GrantPermissionOverride;
use Modules\Identity\Actions\SeedRoleTemplatesForOrganization;
use Modules\Identity\Enums\PermissionOverrideEffect as OverrideEffect;
use Modules\Identity\Models\Permission;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\RolePermission;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserPermissionOverride;
use Modules\Identity\Models\UserRoleAssignment;
use Modules\Identity\Services\PermissionCache;
use Modules\Identity\Services\PermissionResolver;
use Tests\Support\ActsAsRole;
use Tests\Support\TwoTenantFixture;

beforeEach(function (): void {
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-02 10:00:00', 'Asia/Karachi'));
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('resolves deny overrides before grants', function (): void {
    $fixture = TwoTenantFixture::create();
    $branch = $fixture->tenantA['branch1'];

    $user = actingAsRole('cashier', organization: $fixture->orgA, branch: $branch);
    $permission = Permission::query()->where('key', 'identity.user.view')->firstOrFail();

    $owner = actingAsRole('org_owner', organization: $fixture->orgA);

    inBranch($fixture->orgA, $branch, static function () use ($owner, $user, $permission, $branch): void {
        app(GrantPermissionOverride::class)->execute(
            actor: $owner,
            target: $user,
            permission: $permission,
            effect: OverrideEffect::Grant,
            scopeType: ScopeType::Branch,
            scopeId: $branch->id,
            visibility: VisibilityLevel::Branch,
            reason: 'Test grant',
        );

        app(GrantPermissionOverride::class)->execute(
            actor: $owner,
            target: $user,
            permission: $permission,
            effect: OverrideEffect::Deny,
            scopeType: ScopeType::Branch,
            scopeId: $branch->id,
            visibility: VisibilityLevel::Branch,
            reason: 'Test deny wins',
        );
    });

    $resolver = app(PermissionResolver::class);
    expect($resolver->can($user, 'identity.user.view', $branch->id))->toBeFalse();
});

it('ignores expired permission overrides', function (): void {
    $fixture = TwoTenantFixture::create();
    $branch = $fixture->tenantA['branch1'];
    $user = actingAsRole('cashier', organization: $fixture->orgA, branch: $branch);
    $permission = Permission::query()->where('key', 'identity.user.view')->firstOrFail();

    inTenant($fixture->orgA, static function () use ($fixture, $user, $permission, $branch): void {
        UserPermissionOverride::query()->create([
            'user_id' => $user->id,
            'permission_id' => $permission->id,
            'effect' => OverrideEffect::Grant,
            'scope_type' => ScopeType::Branch,
            'scope_id' => $branch->id,
            'visibility' => VisibilityLevel::Branch,
            'reason' => 'Expired grant',
            'expires_at' => CarbonImmutable::now()->subMinute(),
            'granted_by' => $user->id,
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);
        app(PermissionCache::class)->bumpUserVersion((int) $user->id);
    });

    $resolver = app(PermissionResolver::class);
    expect($resolver->can($user, 'identity.user.view', $branch->id))->toBeFalse();
});

it('ignores role assignments that start in the future', function (): void {
    $fixture = TwoTenantFixture::create();
    $branch = $fixture->tenantA['branch1'];
    $user = User::factory()->inOrganization($fixture->orgA)->create();

    inTenant($fixture->orgA, static function () use ($fixture, $user, $branch): void {
        app(SeedRoleTemplatesForOrganization::class)->execute($fixture->orgA);
        $role = Role::query()->where('slug', 'org_admin')->firstOrFail();

        UserRoleAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'scope_type' => ScopeType::Organization,
            'scope_id' => null,
            'starts_on' => CarbonImmutable::now()->addDay()->toDateString(),
            'ends_on' => null,
            'assigned_by' => $user->id,
            'reason' => 'Future assignment',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);
    });

    Tenancy::actAs($fixture->orgA, $branch);
    Tenancy::current()->portal = Portal::App->value;
    test()->actingAs($user);

    $resolver = app(PermissionResolver::class);

    expect($resolver->can($user, 'identity.user.view', $branch->id))->toBeFalse();
});

it('denies org-scope-only permissions to branch-scoped accountants', function (): void {
    $fixture = TwoTenantFixture::create();
    $branch = $fixture->tenantA['branch1'];
    $user = actingAsRole('accountant', organization: $fixture->orgA, branch: $branch);

    $resolver = app(PermissionResolver::class);

    expect($resolver->visibility($user, 'identity.role.view', $branch->id))->toBeNull();
});

it('caps visibility by assignment scope', function (): void {
    $fixture = TwoTenantFixture::create();
    $branch = $fixture->tenantA['branch1'];
    $user = actingAsRole('principal', organization: $fixture->orgA, branch: $branch);

    inTenant($fixture->orgA, static function () use ($fixture): void {
        $role = Role::query()->where('slug', 'principal')->firstOrFail();
        $permission = Permission::query()->where('key', 'identity.user.view')->firstOrFail();

        RolePermission::query()->updateOrCreate(
            ['role_id' => $role->id, 'permission_id' => $permission->id],
            ['visibility' => VisibilityLevel::Organization],
        );
        app(PermissionCache::class)->bumpOrgRoleVersion();
    });

    app(PermissionCache::class)->bumpUserVersion((int) $user->id);

    $resolver = app(PermissionResolver::class);
    expect($resolver->visibility($user, 'identity.user.view', $branch->id))->toBe(VisibilityLevel::Branch);
});

it('applies cache bumps on the next permission check', function (): void {
    $fixture = TwoTenantFixture::create();
    $branch = $fixture->tenantA['branch1'];
    $user = actingAsRole('cashier', organization: $fixture->orgA, branch: $branch);
    $permission = Permission::query()->where('key', 'identity.user.view')->firstOrFail();
    $resolver = app(PermissionResolver::class);

    expect($resolver->can($user, 'identity.user.view', $branch->id))->toBeFalse();

    $owner = actingAsRole('org_owner', organization: $fixture->orgA);

    inBranch($fixture->orgA, $branch, static function () use ($owner, $user, $permission, $branch): void {
        app(GrantPermissionOverride::class)->execute(
            actor: $owner,
            target: $user,
            permission: $permission,
            effect: OverrideEffect::Grant,
            scopeType: ScopeType::Branch,
            scopeId: $branch->id,
            visibility: VisibilityLevel::Branch,
            reason: 'Cached grant',
        );
    });

    test()->actingAs($user);

    expect($resolver->can($user, 'identity.user.view', $branch->id))->toBeTrue();
});

it('lets override expiry lapse without manual cache clears when time advances', function (): void {
    $fixture = TwoTenantFixture::create();
    $branch = $fixture->tenantA['branch1'];
    $user = actingAsRole('cashier', organization: $fixture->orgA, branch: $branch);
    $permission = Permission::query()->where('key', 'identity.user.view')->firstOrFail();
    $resolver = app(PermissionResolver::class);

    $owner = actingAsRole('org_owner', organization: $fixture->orgA);

    inBranch($fixture->orgA, $branch, static function () use ($owner, $user, $permission, $branch): void {
        app(GrantPermissionOverride::class)->execute(
            actor: $owner,
            target: $user,
            permission: $permission,
            effect: OverrideEffect::Grant,
            scopeType: ScopeType::Branch,
            scopeId: $branch->id,
            visibility: VisibilityLevel::Branch,
            reason: 'Short-lived grant',
            expiresAt: CarbonImmutable::now()->addMinutes(20),
        );
    });

    expect($resolver->can($user, 'identity.user.view', $branch->id))->toBeTrue();

    Carbon::setTestNow(CarbonImmutable::now()->addMinutes(25));

    expect($resolver->can($user, 'identity.user.view', $branch->id))->toBeFalse();
});