<?php

declare(strict_types=1);

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Core\Support\Authorization\AssignedScopeRegistry;
use Modules\Core\Support\Authorization\BasePolicy;
use Modules\Identity\Actions\GrantPermissionOverride;
use Modules\Identity\Enums\PermissionOverrideEffect;
use Modules\Identity\Models\Permission;
use Modules\Identity\Models\User;
use Modules\Identity\Policies\UserPolicy;
use Tests\Support\TwoTenantFixture;

final class TestAssignedRecord extends Model
{
    protected $table = 'users';

    public $timestamps = false;

    protected $guarded = [];
}

final class TestAssignedPolicy extends BasePolicy
{
    public function view(Authenticatable $user, User $record): bool
    {
        return $this->allows($user, 'identity.user.view', $record);
    }
}

it('denies branch-scoped users records in another branch', function (): void {
    $fixture = TwoTenantFixture::create();
    $branch1 = $fixture->tenantA['branch1'];
    $branch2 = $fixture->tenantA['branch2'];
    $actor = actingAsRole('principal', organization: $fixture->orgA, branch: $branch1);

    $policy = app(UserPolicy::class);

    expect($policy->allows($actor, 'identity.user.view', (object) [
        'organization_id' => $fixture->orgA->id,
        'branch_id' => $branch2->id,
    ]))->toBeFalse();
});

it('allows own visibility only for owned records', function (): void {
    $fixture = TwoTenantFixture::create();
    $branch = $fixture->tenantA['branch1'];
    $user = actingAsRole('support_staff', organization: $fixture->orgA, branch: $branch);
    $permission = Permission::query()->where('key', 'identity.user.view')->firstOrFail();
    $owner = actingAsRole('org_owner', organization: $fixture->orgA);

    inBranch($fixture->orgA, $branch, static function () use ($owner, $user, $permission, $branch): void {
        app(GrantPermissionOverride::class)->execute(
            actor: $owner,
            target: $user,
            permission: $permission,
            effect: PermissionOverrideEffect::Grant,
            scopeType: ScopeType::Branch,
            scopeId: $branch->id,
            visibility: VisibilityLevel::Own,
            reason: 'Own visibility fixture',
        );
    });

    test()->actingAs($user);

    $policy = app(UserPolicy::class);

    $ownRecord = (object) [
        'organization_id' => $fixture->orgA->id,
        'branch_id' => $branch->id,
        'user_id' => $user->id,
    ];

    $foreignRecord = (object) [
        'organization_id' => $fixture->orgA->id,
        'branch_id' => $branch->id,
        'user_id' => $user->id + 500,
    ];

    expect($policy->allows($user, 'identity.user.view', $ownRecord))->toBeTrue();
    expect($policy->allows($user, 'identity.user.view', $foreignRecord))->toBeFalse();
});

it('honours assigned visibility through AssignedScopeRegistry resolvers', function (): void {
    $fixture = TwoTenantFixture::create();
    $branch = $fixture->tenantA['branch1'];
    $user = actingAsRole('hod', organization: $fixture->orgA, branch: $branch);
    $permission = Permission::query()->where('key', 'identity.user.view')->firstOrFail();
    $owner = actingAsRole('org_owner', organization: $fixture->orgA);

    inBranch($fixture->orgA, $branch, static function () use ($owner, $user, $permission, $branch): void {
        app(GrantPermissionOverride::class)->execute(
            actor: $owner,
            target: $user,
            permission: $permission,
            effect: PermissionOverrideEffect::Grant,
            scopeType: ScopeType::Branch,
            scopeId: $branch->id,
            visibility: VisibilityLevel::Assigned,
            reason: 'Assigned visibility fixture',
        );
    });

    $subject = User::factory()->inOrganization($fixture->orgA)->create();
    $other = User::factory()->inOrganization($fixture->orgA)->create();

    /** @var AssignedScopeRegistry $registry */
    $registry = app(AssignedScopeRegistry::class);
    $registry->register('user', static function (Authenticatable $actor, Builder $query) use ($subject): void {
        unset($actor);
        $query->whereKey($subject->id);
    });

    test()->actingAs($user);

    $policy = app(TestAssignedPolicy::class);

    expect($policy->view($user, $subject))->toBeTrue();
    expect($policy->view($user, $other))->toBeFalse();
});
