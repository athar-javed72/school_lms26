<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Carbon;
use Modules\Core\Contracts\EntitlementChecker;
use Modules\Core\Enums\Portal;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Actions\GrantPermissionOverride;
use Modules\Identity\Actions\SeedRoleTemplatesForOrganization;
use Modules\Identity\Enums\PermissionOverrideEffect as OverrideEffect;
use Modules\Identity\Models\Permission;
use Modules\Identity\Models\PlatformUserRole;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserPermissionOverride;
use Modules\Identity\Models\UserRoleAssignment;
use Modules\Identity\Queries\EffectivePermissionsQuery;
use Modules\Identity\Services\PermissionCache;
use Modules\Identity\Services\PermissionResolver;
use Tests\Support\ActsAsRole;
use Tests\Support\TwoTenantFixture;

beforeEach(function (): void {
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-02 10:00:00', 'Asia/Karachi'));
    ensureIdentityPermissionsSynced();
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('grants from a role assignment and lets deny overrides beat grants', function (): void {
    $fixture = TwoTenantFixture::create();
    $branch = $fixture->tenantA['branch1'];
    $user = actingAsRole('org_admin', organization: $fixture->orgA, branch: $branch);
    $resolver = app(PermissionResolver::class);

    expect($resolver->can($user, 'identity.user.view', $branch->id))->toBeTrue();

    $permission = Permission::query()->where('key', 'identity.user.view')->firstOrFail();
    $owner = actingAsRole('org_owner', organization: $fixture->orgA);

    inBranch($fixture->orgA, $branch, static function () use ($owner, $user, $permission, $branch): void {
        app(GrantPermissionOverride::class)->execute(
            actor: $owner,
            target: $user,
            permission: $permission,
            effect: OverrideEffect::Deny,
            scopeType: ScopeType::Branch,
            scopeId: $branch->id,
            visibility: VisibilityLevel::Branch,
            reason: 'Temporary deny for investigation',
        );
    });

    test()->actingAs($user);
    expect($resolver->can($user, 'identity.user.view', $branch->id))->toBeFalse();
});

it('refuses records outside own branch institution organization and assigned scopes', function (): void {
    $fixture = TwoTenantFixture::create();
    $branch1 = $fixture->tenantA['branch1'];
    $branch2 = $fixture->tenantA['branch2'];
    $institution = $fixture->tenantA['institution'];
    $resolver = app(PermissionResolver::class);

    $ownUser = actingAsRole('support_staff', organization: $fixture->orgA, branch: $branch1);
    $permission = Permission::query()->where('key', 'identity.user.view')->firstOrFail();
    $owner = actingAsRole('org_owner', organization: $fixture->orgA);

    inBranch($fixture->orgA, $branch1, static function () use ($owner, $ownUser, $permission, $branch1): void {
        app(GrantPermissionOverride::class)->execute(
            actor: $owner,
            target: $ownUser,
            permission: $permission,
            effect: OverrideEffect::Grant,
            scopeType: ScopeType::Branch,
            scopeId: $branch1->id,
            visibility: VisibilityLevel::Own,
            reason: 'Own visibility for support staff',
        );
    });

    test()->actingAs($ownUser);
    expect($resolver->can($ownUser, 'identity.user.view', $branch1->id, (object) [
        'organization_id' => $fixture->orgA->id,
        'branch_id' => $branch1->id,
        'user_id' => $ownUser->id,
    ]))->toBeTrue()
        ->and($resolver->can($ownUser, 'identity.user.view', $branch1->id, (object) [
            'organization_id' => $fixture->orgA->id,
            'branch_id' => $branch1->id,
            'created_by' => $ownUser->id + 99,
        ]))->toBeFalse();

    $branchUser = actingAsRole('cashier', organization: $fixture->orgA, branch: $branch1);
    inBranch($fixture->orgA, $branch1, static function () use ($owner, $branchUser, $permission, $branch1): void {
        app(GrantPermissionOverride::class)->execute(
            actor: $owner,
            target: $branchUser,
            permission: $permission,
            effect: OverrideEffect::Grant,
            scopeType: ScopeType::Branch,
            scopeId: $branch1->id,
            visibility: VisibilityLevel::Branch,
            reason: 'Branch visibility for cashier',
        );
    });

    test()->actingAs($branchUser);
    Tenancy::actAs($fixture->orgA, $branch1);
    Tenancy::current()->portal = Portal::App->value;
    Tenancy::current()->allowedBranchIds = [(int) $branch1->id];

    expect($resolver->can($branchUser, 'identity.user.view', $branch1->id, (object) [
        'organization_id' => $fixture->orgA->id,
        'branch_id' => $branch1->id,
    ]))->toBeTrue()
        ->and($resolver->can($branchUser, 'identity.user.view', $branch1->id, (object) [
            'organization_id' => $fixture->orgA->id,
            'branch_id' => $branch2->id,
        ]))->toBeFalse();

    $institutionUser = actingAsRole('principal', organization: $fixture->orgA, branch: $branch1);
    inTenant($fixture->orgA, static function () use ($owner, $institutionUser, $permission, $institution): void {
        app(GrantPermissionOverride::class)->execute(
            actor: $owner,
            target: $institutionUser,
            permission: $permission,
            effect: OverrideEffect::Grant,
            scopeType: ScopeType::Institution,
            scopeId: $institution->id,
            visibility: VisibilityLevel::Institution,
            reason: 'Institution visibility for principal',
        );
    });

    test()->actingAs($institutionUser);
    Tenancy::actAs($fixture->orgA, $branch1);
    Tenancy::current()->portal = Portal::App->value;
    Tenancy::current()->institutionIds = [(int) $institution->id];
    Tenancy::current()->allowedBranchIds = [(int) $branch1->id, (int) $branch2->id];

    expect($resolver->can($institutionUser, 'identity.user.view', $branch1->id, (object) [
        'organization_id' => $fixture->orgA->id,
        'institution_id' => $institution->id,
        'branch_id' => $branch1->id,
    ]))->toBeTrue()
        ->and($resolver->can($institutionUser, 'identity.user.view', $branch1->id, (object) [
            'organization_id' => $fixture->orgA->id,
            'institution_id' => $institution->id + 50,
            'branch_id' => $branch2->id + 50,
        ]))->toBeFalse();

    $orgUser = actingAsRole('org_admin', organization: $fixture->orgA, branch: $branch1);
    expect($resolver->can($orgUser, 'identity.user.view', $branch1->id, (object) [
        'organization_id' => $fixture->orgA->id,
        'branch_id' => $branch2->id,
    ]))->toBeTrue()
        ->and($resolver->can($orgUser, 'identity.user.view', $branch1->id, (object) [
            'organization_id' => $fixture->orgB->id,
            'branch_id' => $branch2->id,
        ]))->toBeFalse();

    $assignedUser = actingAsRole('hod', organization: $fixture->orgA, branch: $branch1);
    inBranch($fixture->orgA, $branch1, static function () use ($owner, $assignedUser, $permission, $branch1): void {
        app(GrantPermissionOverride::class)->execute(
            actor: $owner,
            target: $assignedUser,
            permission: $permission,
            effect: OverrideEffect::Grant,
            scopeType: ScopeType::Branch,
            scopeId: $branch1->id,
            visibility: VisibilityLevel::Assigned,
            reason: 'Assigned visibility never matches bare records',
        );
    });

    test()->actingAs($assignedUser);
    expect($resolver->can($assignedUser, 'identity.user.view', $branch1->id, (object) [
        'organization_id' => $fixture->orgA->id,
        'branch_id' => $branch1->id,
        'user_id' => $assignedUser->id,
    ]))->toBeFalse();
});

it('ignores expired overrides and future-dated role assignments', function (): void {
    $fixture = TwoTenantFixture::create();
    $branch = $fixture->tenantA['branch1'];
    $user = User::factory()->inOrganization($fixture->orgA)->create();
    $permission = Permission::query()->where('key', 'identity.user.view')->firstOrFail();

    inTenant($fixture->orgA, static function () use ($fixture, $user, $permission, $branch): void {
        app(SeedRoleTemplatesForOrganization::class)->execute($fixture->orgA);
        $role = Role::query()->where('slug', 'org_admin')->firstOrFail();

        UserRoleAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'scope_type' => ScopeType::Organization,
            'scope_id' => null,
            'starts_on' => CarbonImmutable::now()->addDays(3)->toDateString(),
            'ends_on' => null,
            'assigned_by' => $user->id,
            'reason' => 'Starts next week',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        UserPermissionOverride::query()->create([
            'user_id' => $user->id,
            'permission_id' => $permission->id,
            'effect' => OverrideEffect::Grant,
            'scope_type' => ScopeType::Branch,
            'scope_id' => $branch->id,
            'visibility' => VisibilityLevel::Branch,
            'reason' => 'Already expired grant',
            'expires_at' => CarbonImmutable::now()->subHour(),
            'granted_by' => $user->id,
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        app(PermissionCache::class)->bumpUserVersion((int) $user->id);
    });

    Tenancy::actAs($fixture->orgA, $branch);
    Tenancy::current()->portal = Portal::App->value;
    test()->actingAs($user);

    expect(app(PermissionResolver::class)->can($user, 'identity.user.view', $branch->id))->toBeFalse();
});

it('refuses a permission when the organization is not entitled to the module', function (): void {
    $fixture = TwoTenantFixture::create();
    $branch = $fixture->tenantA['branch1'];
    $user = actingAsRole('org_owner', organization: $fixture->orgA, branch: $branch);

    $this->app->instance(EntitlementChecker::class, new class implements EntitlementChecker
    {
        public function isEnabled(int $organizationId, string $moduleKey): bool
        {
            return $moduleKey !== 'identity';
        }

        public function enabledModules(int $organizationId): array
        {
            return ['organization', 'settings'];
        }
    });

    $this->app->forgetInstance(PermissionResolver::class);

    expect(app(PermissionResolver::class)->can($user, 'identity.user.view', $branch->id))->toBeFalse();
});

it('refuses permissions whose portal does not match the current context', function (): void {
    $fixture = TwoTenantFixture::create();
    $branch = $fixture->tenantA['branch1'];
    $user = actingAsRole('org_owner', organization: $fixture->orgA, branch: $branch);

    Tenancy::current()->portal = Portal::Guardian->value;

    expect(app(PermissionResolver::class)->visibility($user, 'identity.user.view', $branch->id))->toBeNull();
});

it('resolves platform role grants for platform users and ignores them for tenant users', function (): void {
    $fixture = TwoTenantFixture::create();
    $platformUser = User::factory()->platformUser()->create();
    $role = Role::query()->withoutGlobalScopes()->where('slug', 'platform_super_admin')->firstOrFail();

    PlatformUserRole::query()->create([
        'user_id' => $platformUser->id,
        'role_id' => $role->id,
        'assigned_by' => $platformUser->id,
        'reason' => 'Platform map fixture',
        'created_at' => now(),
    ]);

    Tenancy::forget();
    $context = Tenancy::current();
    $context->portal = Portal::Platform->value;

    $resolver = app(PermissionResolver::class);
    $platformPermission = Permission::query()
        ->where('portal', Portal::Platform)
        ->where('is_deprecated', false)
        ->whereIn('key', $role->rolePermissions()->with('permission')->get()->pluck('permission.key')->filter())
        ->value('key');

    expect($platformPermission)->toBeString()
        ->and($resolver->can($platformUser, (string) $platformPermission))->toBeTrue()
        ->and($resolver->hasSensitivePermission($platformUser))->toBeTrue();

    $tenantUser = actingAsRole('org_owner', organization: $fixture->orgA, branch: $fixture->tenantA['branch1']);
    Tenancy::current()->portal = Portal::Platform->value;

    expect($resolver->can($tenantUser, (string) $platformPermission))->toBeFalse();
});

it('applies role permission changes on the next check after a cache version bump', function (): void {
    $fixture = TwoTenantFixture::create();
    $branch = $fixture->tenantA['branch1'];
    $user = actingAsRole('cashier', organization: $fixture->orgA, branch: $branch);
    $resolver = app(PermissionResolver::class);

    expect($resolver->can($user, 'identity.user.view', $branch->id))->toBeFalse();

    inTenant($fixture->orgA, static function (): void {
        $role = Role::query()->where('slug', 'cashier')->firstOrFail();
        $permission = Permission::query()->where('key', 'identity.user.view')->firstOrFail();
        $role->rolePermissions()->updateOrCreate(
            ['permission_id' => $permission->id],
            ['visibility' => VisibilityLevel::Branch],
        );
        app(PermissionResolver::class)->bumpOrgRoleVersion();
    });

    app(PermissionResolver::class)->bumpUserVersion((int) $user->id);
    test()->actingAs($user);

    expect($resolver->can($user, 'identity.user.view', $branch->id))->toBeTrue();
});

it('matches EffectivePermissionsQuery keys to PermissionResolver visibility for seeded templates', function (): void {
    $fixture = TwoTenantFixture::create();
    $branch = $fixture->tenantA['branch1'];
    ActsAsRole::ensureTenantRbacReady($fixture->orgA);

    $slugs = ['cashier', 'accountant', 'org_admin', 'principal', 'branch_manager'];
    $resolver = app(PermissionResolver::class);
    $query = app(EffectivePermissionsQuery::class);

    foreach ($slugs as $slug) {
        $user = actingAsRole($slug, organization: $fixture->orgA, branch: $branch);
        $rows = $query->forUser($user, $branch->id);
        $keys = array_column($rows, 'key');

        foreach ($rows as $row) {
            $visibility = $resolver->visibility($user, $row['key'], $branch->id);
            expect($visibility)->not->toBeNull("Resolver missing {$row['key']} for {$slug}")
                ->and($visibility?->value)->toBe($row['visibility']);
        }

        $catalog = Permission::query()
            ->where('portal', Portal::App)
            ->where('is_deprecated', false)
            ->pluck('key');

        foreach ($catalog as $key) {
            $allowed = $resolver->visibility($user, (string) $key, $branch->id) !== null;
            expect(in_array($key, $keys, true))->toBe($allowed, "Query/resolver mismatch for {$slug}:{$key}");
        }
    }
});

it('returns null visibility for non-user authenticatables and deprecated permissions', function (): void {
    $fixture = TwoTenantFixture::create();
    $branch = $fixture->tenantA['branch1'];
    $user = actingAsRole('org_owner', organization: $fixture->orgA, branch: $branch);
    $resolver = app(PermissionResolver::class);

    $anonymous = new class implements Authenticatable
    {
        public function getAuthIdentifierName(): string
        {
            return 'id';
        }

        public function getAuthIdentifier(): mixed
        {
            return 1;
        }

        public function getAuthPasswordName(): string
        {
            return 'password';
        }

        public function getAuthPassword(): string
        {
            return '';
        }

        public function getRememberToken(): ?string
        {
            return null;
        }

        public function setRememberToken($value): void {}

        public function getRememberTokenName(): string
        {
            return 'remember_token';
        }
    };

    expect($resolver->visibility($anonymous, 'identity.user.view'))->toBeNull()
        ->and($resolver->can($anonymous, 'identity.user.view'))->toBeFalse()
        ->and($resolver->hasSensitivePermission($anonymous))->toBeFalse()
        ->and($resolver->visibility($user, 'identity.missing.permission'))->toBeNull();
});
