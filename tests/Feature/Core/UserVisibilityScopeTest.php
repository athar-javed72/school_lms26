<?php

declare(strict_types=1);

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Core\Enums\Portal;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Core\Support\Authorization\AssignedScopeRegistry;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Actions\GrantPermissionOverride;
use Modules\Identity\Enums\PermissionOverrideEffect as OverrideEffect;
use Modules\Identity\Models\Permission;
use Modules\Identity\Models\User;
use Tests\Support\TwoTenantFixture;

beforeEach(function (): void {
    ensureIdentityPermissionsSynced();
});

it('lists organization-wide users for org visibility', function (): void {
    $fixture = TwoTenantFixture::create();
    $branch1 = $fixture->tenantA['branch1'];
    $branch2 = $fixture->tenantA['branch2'];
    $owner = actingAsRole('org_owner', organization: $fixture->orgA, branch: $branch1);

    $peer = User::factory()->inOrganization($fixture->orgA)->create(['name' => 'Peer User']);
    $otherBranchUser = User::factory()->inOrganization($fixture->orgA)->create([
        'name' => 'Other Branch User',
        'preferred_branch_id' => $branch2->id,
    ]);

    Tenancy::actAs($fixture->orgA, $branch1);
    Tenancy::current()->portal = Portal::App->value;

    $orgWide = User::query()
        ->visibleTo($owner, 'identity.user.view')
        ->pluck('id')
        ->all();

    expect($orgWide)->toContain($owner->id)
        ->and($orgWide)->toContain($peer->id)
        ->and($orgWide)->toContain($otherBranchUser->id);
});

it('returns no rows without permission and applies assigned resolvers', function (): void {
    $fixture = TwoTenantFixture::create();
    $branch = $fixture->tenantA['branch1'];
    $cashier = actingAsRole('cashier', organization: $fixture->orgA, branch: $branch);
    $target = User::factory()->inOrganization($fixture->orgA)->create(['name' => 'Assigned Target']);

    Tenancy::actAs($fixture->orgA, $branch);
    Tenancy::current()->portal = Portal::App->value;

    expect(User::query()->visibleTo($cashier, 'identity.user.view')->count())->toBe(0);

    app(AssignedScopeRegistry::class)->register('user', static function (Authenticatable $user, $query): void {
        $query->whereKey((int) $user->getAuthIdentifier());
    });

    $hod = actingAsRole('hod', organization: $fixture->orgA, branch: $branch);
    $permission = Permission::query()->where('key', 'identity.user.view')->firstOrFail();
    $owner = actingAsRole('org_owner', organization: $fixture->orgA, branch: $branch);

    inBranch($fixture->orgA, $branch, static function () use ($owner, $hod, $permission, $branch): void {
        app(GrantPermissionOverride::class)->execute(
            actor: $owner,
            target: $hod,
            permission: $permission,
            effect: OverrideEffect::Grant,
            scopeType: ScopeType::Branch,
            scopeId: $branch->id,
            visibility: VisibilityLevel::Assigned,
            reason: 'HOD sees assigned users only',
        );
    });

    Tenancy::actAs($fixture->orgA, $branch);
    Tenancy::current()->portal = Portal::App->value;

    $assignedIds = User::query()
        ->visibleTo($hod, 'identity.user.view')
        ->pluck('id')
        ->all();

    expect($assignedIds)->toBe([(int) $hod->id])
        ->and($assignedIds)->not->toContain($target->id);
});
