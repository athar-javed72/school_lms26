<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Identity\Enums\PermissionOverrideEffect;
use Modules\Identity\Models\Permission;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserPermissionOverride;
use Modules\Identity\Models\UserRoleAssignment;
use Tests\Support\ActsAsRole;
use Tests\Support\TwoTenantFixture;

beforeEach(function (): void {
    $this->fixture = TwoTenantFixture::create();
    $this->host = $this->fixture->tenantA['domain']->domain;
    $this->branch = $this->fixture->tenantA['branch1'];

    ActsAsRole::ensureTenantRbacReady($this->fixture->orgA);
    ActsAsRole::ensureTenantRbacReady($this->fixture->orgB);
});

it('SCR-IAM-014 users show returns 200 with permission, 403 without, 404 for other tenant ULID', function (): void {
    $authorized = actingAsRole('org_admin', organization: $this->fixture->orgA, branch: $this->branch);
    $unauthorized = actingAsRole('cashier', organization: $this->fixture->orgA, branch: $this->branch);
    $local = User::factory()->inOrganization($this->fixture->orgA)->create();
    $foreign = inTenant($this->fixture->orgB, fn () => User::factory()->inOrganization($this->fixture->orgB)->create());

    $this->actingAs($authorized)
        ->get("http://{$this->host}/app/identity/users/{$local->uuid}")
        ->assertOk();

    $this->actingAs($unauthorized)
        ->get("http://{$this->host}/app/identity/users/{$local->uuid}")
        ->assertForbidden();

    $this->actingAs($authorized)
        ->get("http://{$this->host}/app/identity/users/{$foreign->uuid}")
        ->assertNotFound();
});

it('SCR-IAM-013 users edit returns 200 with permission, 403 without, 404 for other tenant ULID and audits update', function (): void {
    $authorized = actingAsRole('org_admin', organization: $this->fixture->orgA, branch: $this->branch);
    $unauthorized = actingAsRole('cashier', organization: $this->fixture->orgA, branch: $this->branch);
    $local = User::factory()->inOrganization($this->fixture->orgA)->create();
    $foreign = inTenant($this->fixture->orgB, fn () => User::factory()->inOrganization($this->fixture->orgB)->create());

    $this->actingAs($authorized)
        ->get("http://{$this->host}/app/identity/users/{$local->uuid}/edit")
        ->assertOk();

    $this->actingAs($unauthorized)
        ->get("http://{$this->host}/app/identity/users/{$local->uuid}/edit")
        ->assertForbidden();

    $this->actingAs($authorized)
        ->get("http://{$this->host}/app/identity/users/{$foreign->uuid}/edit")
        ->assertNotFound();

    $this->actingAs($authorized)
        ->put("http://{$this->host}/app/identity/users/{$local->uuid}", [
            'name' => 'Updated Screen User',
            'locale' => 'en',
            'reason' => 'Screen edit audit reason',
        ])
        ->assertRedirect();

    assertAudited('identity.user.updated', $local->fresh(), 'Screen edit audit reason');

    $this->actingAs($authorized)
        ->put("http://{$this->host}/app/identity/users/{$foreign->uuid}", [
            'name' => 'Should Fail',
            'locale' => 'en',
        ])
        ->assertNotFound();
});

it('SCR-IAM-015 users manage redirects with permission and audits, 403 without, 404 for other tenant ULID', function (): void {
    $authorized = actingAsRole('org_admin', organization: $this->fixture->orgA, branch: $this->branch);
    $unauthorized = actingAsRole('cashier', organization: $this->fixture->orgA, branch: $this->branch);
    $local = User::factory()->locked()->inOrganization($this->fixture->orgA)->create();
    $foreign = inTenant($this->fixture->orgB, fn () => User::factory()->inOrganization($this->fixture->orgB)->create());

    $this->actingAs($authorized)
        ->from("http://{$this->host}/app/identity/users/{$local->uuid}")
        ->post("http://{$this->host}/app/identity/users/{$local->uuid}/manage", [
            'action' => 'unlock',
            'reason' => 'Administrative unlock for screen test',
        ])
        ->assertRedirect();

    assertAudited('identity.user.unlocked', $local->fresh());

    $this->actingAs($unauthorized)
        ->post("http://{$this->host}/app/identity/users/{$local->uuid}/manage", [
            'action' => 'force_password',
        ])
        ->assertForbidden();

    $this->actingAs($authorized)
        ->post("http://{$this->host}/app/identity/users/{$foreign->uuid}/manage", [
            'action' => 'force_password',
        ])
        ->assertNotFound();
});

it('SCR-IAM-016 users deactivate redirects with permission and audits, 403 without, 404 for other tenant ULID', function (): void {
    $authorized = actingAsRole('org_admin', organization: $this->fixture->orgA, branch: $this->branch);
    $unauthorized = actingAsRole('cashier', organization: $this->fixture->orgA, branch: $this->branch);
    $local = User::factory()->inOrganization($this->fixture->orgA)->create();
    $foreign = inTenant($this->fixture->orgB, fn () => User::factory()->inOrganization($this->fixture->orgB)->create());

    $this->actingAs($authorized)
        ->post("http://{$this->host}/app/identity/users/{$local->uuid}/deactivate", [
            'reason' => 'Deactivate for screen authorization test',
        ])
        ->assertRedirect();

    assertAudited('identity.user.deactivated', $local->fresh());

    $this->actingAs($unauthorized)
        ->post("http://{$this->host}/app/identity/users/{$local->uuid}/deactivate", [
            'reason' => 'Deactivate for screen authorization test',
        ])
        ->assertForbidden();

    $this->actingAs($authorized)
        ->post("http://{$this->host}/app/identity/users/{$foreign->uuid}/deactivate", [
            'reason' => 'Deactivate for screen authorization test',
        ])
        ->assertNotFound();
});

it('SCR-IAM-019 roles edit returns 200 with permission, 403 without, 404 for other tenant ULID and audits permission update', function (): void {
    $authorized = actingAsRole('org_owner', organization: $this->fixture->orgA, branch: $this->branch);
    $unauthorized = actingAsRole('cashier', organization: $this->fixture->orgA, branch: $this->branch);

    $localRole = inTenant($this->fixture->orgA, fn (): Role => Role::query()->where('slug', 'vice_principal')->firstOrFail());
    $foreignRole = inTenant($this->fixture->orgB, fn (): Role => Role::query()->where('slug', 'vice_principal')->firstOrFail());
    $permission = Permission::query()->where('key', 'identity.user.view')->firstOrFail();

    $this->actingAs($authorized)
        ->get("http://{$this->host}/app/identity/roles/{$localRole->uuid}/edit")
        ->assertOk();

    $this->actingAs($unauthorized)
        ->get("http://{$this->host}/app/identity/roles/{$localRole->uuid}/edit")
        ->assertForbidden();

    $this->actingAs($authorized)
        ->get("http://{$this->host}/app/identity/roles/{$foreignRole->uuid}/edit")
        ->assertNotFound();

    $this->actingAs($authorized)
        ->put("http://{$this->host}/app/identity/roles/{$localRole->uuid}", [
            'permissions' => [
                (string) $permission->id => VisibilityLevel::Branch->value,
            ],
            'reason' => 'Role matrix update screen test',
        ])
        ->assertRedirect();

    assertAudited('identity.role.permissions_updated', $localRole->fresh());

    $this->actingAs($authorized)
        ->put("http://{$this->host}/app/identity/roles/{$foreignRole->uuid}", [
            'permissions' => [
                (string) $permission->id => VisibilityLevel::Branch->value,
            ],
            'reason' => 'Role matrix update screen test',
        ])
        ->assertNotFound();
});

it('SCR-IAM-021 roles reset redirects with permission and audits, 403 without, 404 for other tenant ULID', function (): void {
    $authorized = actingAsRole('org_owner', organization: $this->fixture->orgA, branch: $this->branch);
    $unauthorized = actingAsRole('cashier', organization: $this->fixture->orgA, branch: $this->branch);

    $localRole = inTenant($this->fixture->orgA, fn (): Role => Role::query()->where('slug', 'class_teacher')->firstOrFail());
    $foreignRole = inTenant($this->fixture->orgB, fn (): Role => Role::query()->where('slug', 'class_teacher')->firstOrFail());

    $this->actingAs($authorized)
        ->post("http://{$this->host}/app/identity/roles/{$localRole->uuid}/reset", [
            'reason' => 'Reset role template screen test',
        ])
        ->assertRedirect();

    assertAudited('identity.role.template_reset', $localRole->fresh());

    $this->actingAs($unauthorized)
        ->post("http://{$this->host}/app/identity/roles/{$localRole->uuid}/reset", [
            'reason' => 'Reset role template screen test',
        ])
        ->assertForbidden();

    $this->actingAs($authorized)
        ->post("http://{$this->host}/app/identity/roles/{$foreignRole->uuid}/reset", [
            'reason' => 'Reset role template screen test',
        ])
        ->assertNotFound();
});

it('SCR-IAM-022 role assignments create returns 200 with permission, 403 without, and store/revoke audit with 404 for other tenant', function (): void {
    $authorized = actingAsRole('org_admin', organization: $this->fixture->orgA, branch: $this->branch);
    $unauthorized = actingAsRole('cashier', organization: $this->fixture->orgA, branch: $this->branch);
    $target = User::factory()->inOrganization($this->fixture->orgA)->create();
    $foreignUser = inTenant($this->fixture->orgB, fn () => User::factory()->inOrganization($this->fixture->orgB)->create());
    $role = inTenant($this->fixture->orgA, fn (): Role => Role::query()->where('slug', 'cashier')->firstOrFail());

    $this->actingAs($authorized)
        ->get("http://{$this->host}/app/identity/role-assignments/create?user={$target->uuid}")
        ->assertOk();

    $this->actingAs($unauthorized)
        ->get("http://{$this->host}/app/identity/role-assignments/create?user={$target->uuid}")
        ->assertForbidden();

    $this->actingAs($authorized)
        ->post("http://{$this->host}/app/identity/role-assignments", [
            'user_uuid' => $target->uuid,
            'role_uuid' => $role->uuid,
            'scope_type' => ScopeType::Branch->value,
            'scope_uuid' => $this->branch->uuid,
            'visibility' => VisibilityLevel::Branch->value,
            'starts_on' => CarbonImmutable::today()->toDateString(),
            'reason' => 'Assign role screen authorization test',
        ])
        ->assertRedirect();

    assertAudited('identity.role_assignment.assigned');

    $assignment = inTenant($this->fixture->orgA, fn (): UserRoleAssignment => UserRoleAssignment::query()
        ->where('user_id', $target->id)
        ->where('role_id', $role->id)
        ->latest('id')
        ->firstOrFail());

    $foreignAssignment = inTenant($this->fixture->orgB, function () use ($foreignUser): UserRoleAssignment {
        $foreignRole = Role::query()->where('slug', 'class_teacher')->firstOrFail();

        return UserRoleAssignment::factory()->create([
            'user_id' => $foreignUser->id,
            'role_id' => $foreignRole->id,
            'assigned_by' => $foreignUser->id,
        ]);
    });

    $this->actingAs($unauthorized)
        ->delete("http://{$this->host}/app/identity/role-assignments/{$assignment->uuid}", [
            'reason' => 'Revoke role screen authorization test',
        ])
        ->assertForbidden();

    $this->actingAs($authorized)
        ->delete("http://{$this->host}/app/identity/role-assignments/{$foreignAssignment->uuid}", [
            'reason' => 'Revoke role screen authorization test',
        ])
        ->assertNotFound();

    $this->actingAs($authorized)
        ->delete("http://{$this->host}/app/identity/role-assignments/{$assignment->uuid}", [
            'reason' => 'Revoke role screen authorization test',
        ])
        ->assertRedirect();

    assertAudited('identity.role_assignment.revoked');
});

it('SCR-IAM-023 permission overrides index/create/revoke with permission gates, 404 for other tenant, and audits', function (): void {
    $authorized = actingAsRole('org_admin', organization: $this->fixture->orgA, branch: $this->branch);
    $unauthorized = actingAsRole('cashier', organization: $this->fixture->orgA, branch: $this->branch);
    $target = User::factory()->inOrganization($this->fixture->orgA)->create();
    $foreignUser = inTenant($this->fixture->orgB, fn () => User::factory()->inOrganization($this->fixture->orgB)->create());
    $permission = Permission::query()->where('key', 'identity.user.view')->firstOrFail();

    $this->actingAs($authorized)
        ->get("http://{$this->host}/app/identity/permission-overrides")
        ->assertOk();

    $this->actingAs($unauthorized)
        ->get("http://{$this->host}/app/identity/permission-overrides")
        ->assertForbidden();

    $this->actingAs($authorized)
        ->from("http://{$this->host}/app/identity/permission-overrides")
        ->post("http://{$this->host}/app/identity/permission-overrides", [
            'user_uuid' => $target->uuid,
            'permission_id' => $permission->id,
            'effect' => PermissionOverrideEffect::Grant->value,
            'scope_type' => ScopeType::Organization->value,
            'visibility' => VisibilityLevel::Organization->value,
            'reason' => 'Grant override screen authorization test',
        ])
        ->assertRedirect();

    assertAudited('identity.permission_override.granted');

    $override = inTenant($this->fixture->orgA, fn (): UserPermissionOverride => UserPermissionOverride::query()
        ->where('user_id', $target->id)
        ->where('permission_id', $permission->id)
        ->latest('id')
        ->firstOrFail());

    $foreignOverride = inTenant($this->fixture->orgB, function () use ($foreignUser, $permission): UserPermissionOverride {
        return UserPermissionOverride::factory()->create([
            'user_id' => $foreignUser->id,
            'permission_id' => $permission->id,
            'granted_by' => $foreignUser->id,
            'reason' => 'Foreign override for isolation test',
        ]);
    });

    $this->actingAs($unauthorized)
        ->delete("http://{$this->host}/app/identity/permission-overrides/{$override->uuid}", [
            'reason' => 'Revoke override screen authorization test',
        ])
        ->assertForbidden();

    $this->actingAs($authorized)
        ->delete("http://{$this->host}/app/identity/permission-overrides/{$foreignOverride->uuid}", [
            'reason' => 'Revoke override screen authorization test',
        ])
        ->assertNotFound();

    $this->actingAs($authorized)
        ->from("http://{$this->host}/app/identity/permission-overrides")
        ->delete("http://{$this->host}/app/identity/permission-overrides/{$override->uuid}", [
            'reason' => 'Revoke override screen authorization test',
        ])
        ->assertRedirect();

    assertAudited('identity.permission_override.revoked');
});

it('SCR-IAM-024 effective permissions returns 200 with permission, 403 without, 404 for other tenant ULID', function (): void {
    $authorized = actingAsRole('org_admin', organization: $this->fixture->orgA, branch: $this->branch);
    $unauthorized = actingAsRole('cashier', organization: $this->fixture->orgA, branch: $this->branch);
    $local = User::factory()->inOrganization($this->fixture->orgA)->create();
    $foreign = inTenant($this->fixture->orgB, fn () => User::factory()->inOrganization($this->fixture->orgB)->create());

    $this->actingAs($authorized)
        ->get("http://{$this->host}/app/identity/effective-permissions/{$local->uuid}")
        ->assertOk();

    $this->actingAs($unauthorized)
        ->get("http://{$this->host}/app/identity/effective-permissions/{$local->uuid}")
        ->assertForbidden();

    $this->actingAs($authorized)
        ->get("http://{$this->host}/app/identity/effective-permissions/{$foreign->uuid}")
        ->assertNotFound();
});

it('SCR-IAM-025 sessions destroy redirects with permission and audits, 403 without, 404 for other tenant session', function (): void {
    $authorized = actingAsRole('it_admin', organization: $this->fixture->orgA, branch: $this->branch);
    $unauthorized = actingAsRole('cashier', organization: $this->fixture->orgA, branch: $this->branch);
    $localUser = User::factory()->inOrganization($this->fixture->orgA)->create();
    $foreignUser = inTenant($this->fixture->orgB, fn () => User::factory()->inOrganization($this->fixture->orgB)->create());

    $localSessionId = (string) Str::random(40);
    $foreignSessionId = (string) Str::random(40);

    DB::table('sessions')->insert([
        [
            'id' => $localSessionId,
            'user_id' => $localUser->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Pest',
            'payload' => 'payload-a',
            'last_activity' => time(),
        ],
        [
            'id' => $foreignSessionId,
            'user_id' => $foreignUser->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Pest',
            'payload' => 'payload-b',
            'last_activity' => time(),
        ],
    ]);

    $this->actingAs($unauthorized)
        ->delete("http://{$this->host}/app/identity/sessions-admin/{$localSessionId}")
        ->assertForbidden();

    $this->actingAs($authorized)
        ->delete("http://{$this->host}/app/identity/sessions-admin/{$foreignSessionId}")
        ->assertNotFound();

    $this->actingAs($authorized)
        ->from("http://{$this->host}/app/identity/sessions-admin")
        ->delete("http://{$this->host}/app/identity/sessions-admin/{$localSessionId}")
        ->assertRedirect();

    assertAudited('identity.session.revoked');
    expect(DB::table('sessions')->where('id', $localSessionId)->exists())->toBeFalse();
});
