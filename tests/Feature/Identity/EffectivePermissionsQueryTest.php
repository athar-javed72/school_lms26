<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Identity\Actions\GrantPermissionOverride;
use Modules\Identity\Enums\PermissionOverrideEffect;
use Modules\Identity\Models\Permission;
use Modules\Identity\Queries\EffectivePermissionsQuery;
use Modules\Identity\Services\PermissionResolver;
use Tests\Support\TwoTenantFixture;

beforeEach(function (): void {
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-02 10:00:00', 'Asia/Karachi'));
    ensureIdentityPermissionsSynced();
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('excludes deny overrides and labels grant override sources', function (): void {
    $fixture = TwoTenantFixture::create();
    $branch = $fixture->tenantA['branch1'];
    $user = actingAsRole('cashier', organization: $fixture->orgA, branch: $branch);
    $owner = actingAsRole('org_owner', organization: $fixture->orgA);
    $view = Permission::query()->where('key', 'identity.user.view')->firstOrFail();

    inBranch($fixture->orgA, $branch, static function () use ($owner, $user, $view, $branch): void {
        app(GrantPermissionOverride::class)->execute(
            actor: $owner,
            target: $user,
            permission: $view,
            effect: PermissionOverrideEffect::Grant,
            scopeType: ScopeType::Branch,
            scopeId: $branch->id,
            visibility: VisibilityLevel::Branch,
            reason: 'Grant listed in effective permissions',
        );
    });

    test()->actingAs($user);
    $rows = app(EffectivePermissionsQuery::class)->forUser($user, $branch->id);
    $granted = collect($rows)->firstWhere('key', 'identity.user.view');

    expect($granted)->not->toBeNull()
        ->and($granted['source'])->toBe(__('identity::screens.effective_permissions.source_override'))
        ->and($granted['visibility'])->toBe(VisibilityLevel::Branch->value);

    inBranch($fixture->orgA, $branch, static function () use ($owner, $user, $view, $branch): void {
        app(GrantPermissionOverride::class)->execute(
            actor: $owner,
            target: $user,
            permission: $view,
            effect: PermissionOverrideEffect::Deny,
            scopeType: ScopeType::Branch,
            scopeId: $branch->id,
            visibility: VisibilityLevel::Branch,
            reason: 'Deny removes the effective row',
        );
    });

    $afterDeny = app(EffectivePermissionsQuery::class)->forUser($user, $branch->id);
    expect(collect($afterDeny)->firstWhere('key', 'identity.user.view'))->toBeNull()
        ->and(app(PermissionResolver::class)->can($user, 'identity.user.view', $branch->id))->toBeFalse();
});

it('labels role sources and includes institution scoped grants for matching branches', function (): void {
    $fixture = TwoTenantFixture::create();
    $branch = $fixture->tenantA['branch1'];
    $otherBranch = $fixture->tenantA['branch2'];
    $institution = $fixture->tenantA['institution'];
    $user = actingAsRole('principal', organization: $fixture->orgA, branch: $branch);
    $owner = actingAsRole('org_owner', organization: $fixture->orgA);
    $permission = Permission::query()->where('key', 'identity.user.view')->firstOrFail();

    inTenant($fixture->orgA, static function () use ($owner, $user, $permission, $institution): void {
        app(GrantPermissionOverride::class)->execute(
            actor: $owner,
            target: $user,
            permission: $permission,
            effect: PermissionOverrideEffect::Grant,
            scopeType: ScopeType::Institution,
            scopeId: $institution->id,
            visibility: VisibilityLevel::Institution,
            reason: 'Institution grant for principal listing',
        );
    });

    test()->actingAs($user);

    $atBranch = app(EffectivePermissionsQuery::class)->forUser($user, $branch->id);
    $row = collect($atBranch)->firstWhere('key', 'identity.user.view');
    expect($row)->not->toBeNull()
        ->and($row['visibility'])->toBe(VisibilityLevel::Institution->value)
        ->and($row['source'])->toBe(__('identity::screens.effective_permissions.source_override'));

    $roleSourced = collect($atBranch)->first(
        static fn (array $item): bool => $item['source'] !== __('identity::screens.effective_permissions.source_override')
            && $item['source'] !== __('identity::screens.effective_permissions.source_unknown'),
    );
    expect($roleSourced)->not->toBeNull();

    // Org-level (null branch) uses the organization bucket; institution-only grants stay branch-bucketed.
    $orgLevel = app(EffectivePermissionsQuery::class)->forUser($user, null);
    expect(collect($orgLevel)->firstWhere('key', 'identity.user.view'))->toBeNull();

    // Same institution branch still sees the institution-scoped grant.
    if ((int) $otherBranch->institution_id === (int) $institution->id) {
        expect(collect(app(EffectivePermissionsQuery::class)->forUser($user, $otherBranch->id))
            ->firstWhere('key', 'identity.user.view'))->not->toBeNull();
    }
});
