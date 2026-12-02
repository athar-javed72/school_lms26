<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Modules\Core\Http\Middleware\SetBranchContext;
use Modules\Core\Tenancy\TenantContext;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserRoleAssignment;
use Modules\Core\Enums\ScopeType;
use Modules\Identity\Actions\SeedRoleTemplatesForOrganization;
use Modules\Identity\Models\Role;
use Tests\Support\ActsAsRole;
use Tests\Support\TwoTenantFixture;

beforeEach(function (): void {
    Route::middleware('portal.app')->get('/_test/branch/context', static function (TenantContext $context) {
        return response()->json([
            'allowed' => $context->allowedBranchIds,
            'active' => $context->activeBranchId,
            'all_branches' => $context->isAllBranchesMode(),
        ]);
    });
});

it('sets allowed branches per assignment scope type', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    $branch1 = $fixture->tenantA['branch1'];
    $branch2 = $fixture->tenantA['branch2'];

    $orgUser = actingAsRole('org_owner', organization: $fixture->orgA);
    $response = $this->actingAs($orgUser)->get("http://{$host}/_test/branch/context")->assertOk();
    expect($response->json('allowed'))->toContain($branch1->id, $branch2->id);

    $branchUser = actingAsRole('principal', organization: $fixture->orgA, branch: $branch1);
    $response = $this->actingAs($branchUser)->get("http://{$host}/_test/branch/context")->assertOk();
    expect($response->json('allowed'))->toBe([$branch1->id]);
});

it('allows all-branches read mode only for organization or institution scope', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    $institution = $fixture->tenantA['institution'];

    ActsAsRole::ensurePermissionsSynced();
    inTenant($fixture->orgA, static fn () => app(SeedRoleTemplatesForOrganization::class)->execute($fixture->orgA));

    $institutionUser = inTenant($fixture->orgA, static function () use ($fixture, $institution) {
        $user = User::factory()->inOrganization($fixture->orgA)->create();
        $role = Role::query()->where('slug', 'hr_manager')->firstOrFail();

        UserRoleAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'scope_type' => ScopeType::Institution,
            'scope_id' => $institution->id,
            'starts_on' => now()->toDateString(),
            'assigned_by' => $user->id,
            'reason' => 'Institution manager',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        return $user;
    });

    $this->actingAs($institutionUser)
        ->withSession([SetBranchContext::SESSION_ALL_BRANCHES => true])
        ->get("http://{$host}/_test/branch/context")
        ->assertOk()
        ->assertJsonPath('all_branches', true);

    $branchUser = actingAsRole('cashier', organization: $fixture->orgA, branch: $fixture->tenantA['branch1']);
    $this->actingAs($branchUser)
        ->withSession([SetBranchContext::SESSION_ALL_BRANCHES => true])
        ->get("http://{$host}/_test/branch/context")
        ->assertOk()
        ->assertJsonPath('all_branches', false);
});

it('falls back from invalid session branch to preferred then first allowed', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    $branch1 = $fixture->tenantA['branch1'];
    $branch2 = $fixture->tenantA['branch2'];

    $user = User::factory()->inOrganization($fixture->orgA)->create([
        'preferred_branch_id' => $branch2->id,
    ]);
    actingAsRole('org_owner', organization: $fixture->orgA, user: $user);

    $this->actingAs($user)
        ->withSession([SetBranchContext::SESSION_ACTIVE_BRANCH => 999_999])
        ->get("http://{$host}/_test/branch/context")
        ->assertOk()
        ->assertJsonPath('active', $branch2->id);

    $user->forceFill(['preferred_branch_id' => null])->save();

    $this->actingAs($user)
        ->withSession([SetBranchContext::SESSION_ACTIVE_BRANCH => 999_999])
        ->get("http://{$host}/_test/branch/context")
        ->assertOk()
        ->assertJsonPath('active', $branch1->id);
});