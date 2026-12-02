<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Modules\Core\Enums\Portal;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Identity\Actions\GrantPermissionOverride;
use Modules\Identity\Actions\SeedRoleTemplatesForOrganization;
use Modules\Identity\Enums\PermissionOverrideEffect;
use Modules\Identity\Models\IdentityPermissionSuggestion;
use Modules\Identity\Models\Permission;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\RolePermission;
use Modules\Identity\Services\PermissionCache;
use Modules\Identity\Services\PermissionResolver;
use Modules\Identity\Support\PermissionRegistry;
use Tests\Support\ActsAsRole;
use Tests\Support\TwoTenantFixture;

it('runs idempotently', function (): void {
    $fixture = TwoTenantFixture::create();
    ActsAsRole::ensurePermissionsSynced();
    inTenant($fixture->orgA, static fn () => app(SeedRoleTemplatesForOrganization::class)->execute($fixture->orgA));

    $first = Artisan::call('identity:sync-permissions');
    $second = Artisan::call('identity:sync-permissions');

    expect($first)->toBe(0)->and($second)->toBe(0);
});

it('grants newly registered keys to uncustomized template roles', function (): void {
    $fixture = TwoTenantFixture::create();
    ActsAsRole::ensurePermissionsSynced();
    inTenant($fixture->orgA, static fn () => app(SeedRoleTemplatesForOrganization::class)->execute($fixture->orgA));

    /** @var PermissionRegistry $registry */
    $registry = app(PermissionRegistry::class);
    $registry->register([
        'key' => 'core.test_fixture.view',
        'module' => 'core',
        'resource' => 'test_fixture',
        'action' => 'view',
        'label_en' => 'Test fixture',
        'label_ur' => 'Test fixture',
        'is_sensitive' => false,
        'allowed_scope_types' => ['organization', 'institution', 'branch'],
        'portal' => Portal::App->value,
        'release' => 'R1',
        'org_scope_only' => false,
        'default_template_roles' => ['principal' => null],
    ]);

    Artisan::call('identity:sync-permissions');

    inTenant($fixture->orgA, static function (): void {
        $role = Role::query()->where('slug', 'principal')->firstOrFail();
        $permission = Permission::query()->where('key', 'core.test_fixture.view')->firstOrFail();

        expect(RolePermission::query()->where('role_id', $role->id)->where('permission_id', $permission->id)->exists())
            ->toBeTrue();
    });
});

it('records suggestions for customized roles instead of auto-granting', function (): void {
    $fixture = TwoTenantFixture::create();
    ActsAsRole::ensurePermissionsSynced();
    inTenant($fixture->orgA, static fn () => app(SeedRoleTemplatesForOrganization::class)->execute($fixture->orgA));

    inTenant($fixture->orgA, static function (): void {
        $role = Role::query()->where('slug', 'principal')->firstOrFail();
        $role->forceFill(['is_customized' => true])->save();
    });

    /** @var PermissionRegistry $registry */
    $registry = app(PermissionRegistry::class);
    $registry->register([
        'key' => 'core.custom_fixture.view',
        'module' => 'core',
        'resource' => 'custom_fixture',
        'action' => 'view',
        'label_en' => 'Custom fixture',
        'label_ur' => 'Custom fixture',
        'is_sensitive' => false,
        'allowed_scope_types' => ['organization', 'institution', 'branch'],
        'portal' => Portal::App->value,
        'release' => 'R1',
        'org_scope_only' => false,
        'default_template_roles' => ['principal' => null],
    ]);

    Artisan::call('identity:sync-permissions');

    inTenant($fixture->orgA, static function (): void {
        $role = Role::query()->where('slug', 'principal')->firstOrFail();
        $permission = Permission::query()->where('key', 'core.custom_fixture.view')->firstOrFail();

        expect(RolePermission::query()->where('role_id', $role->id)->where('permission_id', $permission->id)->exists())
            ->toBeFalse();
        expect(IdentityPermissionSuggestion::query()
            ->where('role_id', $role->id)
            ->where('permission_id', $permission->id)
            ->exists())->toBeTrue();
    });
});

it('stops granting deprecated permission keys', function (): void {
    $fixture = TwoTenantFixture::create();
    $branch = $fixture->tenantA['branch1'];

    ActsAsRole::ensureTenantRbacReady($fixture->orgA);

    $permission = Permission::query()->create([
        'key' => 'core.legacy_fixture.view',
        'module' => 'core',
        'resource' => 'legacy_fixture',
        'action' => 'view',
        'label_en' => 'Legacy',
        'label_ur' => 'Legacy',
        'is_sensitive' => false,
        'org_scope_only' => false,
        'allowed_scope_types' => ['branch'],
        'portal' => Portal::App->value,
        'release' => 'R1',
        'default_template_roles' => [],
        'is_deprecated' => false,
    ]);

    $user = actingAsRole('cashier', organization: $fixture->orgA, branch: $branch);
    $owner = actingAsRole('org_owner', organization: $fixture->orgA);

    inBranch($fixture->orgA, $branch, static function () use ($owner, $user, $permission, $branch): void {
        app(GrantPermissionOverride::class)->execute(
            actor: $owner,
            target: $user,
            permission: $permission,
            effect: PermissionOverrideEffect::Grant,
            scopeType: ScopeType::Branch,
            scopeId: $branch->id,
            visibility: VisibilityLevel::Branch,
            reason: 'Legacy grant before deprecation',
        );
    });

    test()->actingAs($user);
    expect(app(PermissionResolver::class)->can($user, 'core.legacy_fixture.view', $branch->id))
        ->toBeTrue();

    $permission->forceFill(['is_deprecated' => true])->save();
    app(PermissionCache::class)->bumpUserVersion((int) $user->id);

    expect(app(PermissionResolver::class)->can($user, 'core.legacy_fixture.view', $branch->id))
        ->toBeFalse();
});
