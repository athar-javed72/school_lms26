<?php

declare(strict_types=1);

use Modules\Identity\Actions\AssignRole;
use Modules\Identity\Actions\CreateStaffUser;
use Modules\Identity\Models\User;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Enums\VisibilityLevel;
use Carbon\CarbonImmutable;
use Modules\Identity\Actions\SeedRoleTemplatesForOrganization;
use Modules\Identity\Models\Role;
use Tests\Support\ActsAsRole;
use Tests\Support\TwoTenantFixture;

it('authorizes identity user screens per permission and tenant boundary', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;

    ActsAsRole::ensureTenantRbacReady($fixture->orgA);

    $authorized = actingAsRole('org_admin', organization: $fixture->orgA, branch: $fixture->tenantA['branch1']);
    $unauthorized = actingAsRole('cashier', organization: $fixture->orgA, branch: $fixture->tenantA['branch1']);
    $victim = inTenant($fixture->orgB, static fn () => User::factory()->inOrganization($fixture->orgB)->create());

    $this->actingAs($authorized)->get("http://{$host}/app/identity/users")->assertOk();
    $this->actingAs($unauthorized)->get("http://{$host}/app/identity/users")->assertForbidden();
    $this->actingAs($authorized)->get("http://{$host}/app/identity/users/{$victim->uuid}")->assertNotFound();
});

it('records audit entries when creating users, assigning roles, and updating role permissions', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    $branch = $fixture->tenantA['branch1'];
    $actor = actingAsRole('org_owner', organization: $fixture->orgA, branch: $branch);

    inBranch($fixture->orgA, $branch, static function (): void {
        app(CreateStaffUser::class)->execute(
            name: 'Screen User',
            locale: 'en',
            email: 'screen-user@alpha.test',
        );
    });

    assertAudited('identity.user.created');

    $target = User::factory()->inOrganization($fixture->orgA)->create();
    $role = Role::query()->where('slug', 'cashier')->firstOrFail();

    inTenant($fixture->orgA, static function () use ($actor, $target, $role, $branch): void {
        app(AssignRole::class)->execute(
            actor: $actor,
            target: $target,
            role: $role,
            scopeType: ScopeType::Branch,
            scopeId: $branch->id,
            visibility: VisibilityLevel::Branch,
            startsOn: CarbonImmutable::today(),
            reason: 'Screen assignment audit',
        );
    });

    assertAudited('identity.role_assignment.assigned');

    $permission = \Modules\Identity\Models\Permission::query()->where('key', 'identity.user.view')->firstOrFail();

    inTenant($fixture->orgA, static function () use ($actor, $role, $permission): void {
        app(\Modules\Identity\Actions\UpdateRolePermissions::class)->execute(
            $role,
            [$permission->id => VisibilityLevel::Branch],
            'Permission matrix audit test',
        );
    });

    assertAudited('identity.role.permissions_updated');
});