<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Actions\CreateCustomRole;
use Modules\Identity\Actions\SeedRoleTemplatesForOrganization;
use Modules\Identity\Models\Permission;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserRoleAssignment;
use Modules\Identity\Services\SubsetRuleChecker;
use Tests\Support\ActsAsRole;
use Tests\Support\TwoTenantFixture;

beforeEach(function (): void {
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-02 10:00:00', 'Asia/Karachi'));
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('detects active org owners and lets them bypass escalation when assigning roles', function (): void {
    $fixture = TwoTenantFixture::create();
    $checker = app(SubsetRuleChecker::class);
    $branch = $fixture->tenantA['branch1'];
    $actor = actingAsRole('org_owner', organization: $fixture->orgA, branch: $branch);

    inTenant($fixture->orgA, static function () use ($checker, $actor): void {
        $role = Role::query()->where('slug', 'org_admin')->firstOrFail();

        expect($checker->actorHasActiveOrgOwner($actor))->toBeTrue();

        $checker->assertCanAssignRole(
            actor: $actor,
            role: $role,
            scopeType: ScopeType::Organization,
            scopeId: null,
            assignmentVisibility: VisibilityLevel::Organization,
            startsOn: CarbonImmutable::today(),
        );
    });
});

it('rejects role assignment when the actor cannot cover every permission in the role', function (): void {
    $fixture = TwoTenantFixture::create();
    $checker = app(SubsetRuleChecker::class);
    $branch = $fixture->tenantA['branch1'];
    $actor = actingAsRole('org_admin', organization: $fixture->orgA, branch: $branch);

    inTenant($fixture->orgA, static function () use ($checker, $actor): void {
        $role = Role::query()->where('slug', 'org_owner')->firstOrFail();
        $role->loadMissing('rolePermissions.permission');

        expect(static fn () => $checker->assertCanAssignRole(
            actor: $actor,
            role: $role,
            scopeType: ScopeType::Organization,
            scopeId: null,
            assignmentVisibility: VisibilityLevel::Organization,
            startsOn: CarbonImmutable::today(),
        ))->toThrow(DomainRuleViolation::class, __('identity::errors.escalation_denied'));
    });
});

it('enforces assigner scope for organization, institution, and branch contexts', function (): void {
    $fixture = TwoTenantFixture::create();
    $checker = app(SubsetRuleChecker::class);
    $institution = $fixture->tenantA['institution'];
    $branch1 = $fixture->tenantA['branch1'];
    $branch2 = $fixture->tenantA['branch2'];

    $orgAdmin = actingAsRole('org_admin', organization: $fixture->orgA, branch: $branch1);
    $branchManager = actingAsRole('branch_manager', organization: $fixture->orgA, branch: $branch1);
    $cashier = actingAsRole('cashier', organization: $fixture->orgA, branch: $branch1);

    inTenant($fixture->orgA, static function () use (
        $checker,
        $orgAdmin,
        $branchManager,
        $cashier,
        $institution,
        $branch1,
        $branch2,
    ): void {
        $checker->assertAssignerScope($orgAdmin, ScopeType::Organization, null);
        $checker->assertAssignerScope($orgAdmin, ScopeType::Institution, $institution->id);

        expect(static fn () => $checker->assertAssignerScope($branchManager, ScopeType::Organization, null))
            ->toThrow(DomainRuleViolation::class, __('identity::errors.invalid_scope'));

        $institutionActor = User::factory()->inOrganization($orgAdmin->organization_id)->create();
        $role = Role::query()->where('slug', 'hr_manager')->firstOrFail();
        UserRoleAssignment::query()->create([
            'user_id' => $institutionActor->id,
            'role_id' => $role->id,
            'scope_type' => ScopeType::Institution,
            'scope_id' => $institution->id,
            'starts_on' => CarbonImmutable::today()->toDateString(),
            'assigned_by' => $institutionActor->id,
            'reason' => 'Institution scoped manager',
            'created_by' => $institutionActor->id,
            'updated_by' => $institutionActor->id,
        ]);

        $checker->assertAssignerScope($institutionActor, ScopeType::Institution, $institution->id);

        expect(static fn () => $checker->assertAssignerScope($institutionActor, ScopeType::Institution, 9_999_999))
            ->toThrow(DomainRuleViolation::class, __('identity::errors.invalid_scope'));

        expect(static fn () => $checker->assertAssignerScope($cashier, ScopeType::Branch, null))
            ->toThrow(DomainRuleViolation::class, __('identity::errors.invalid_scope'));

        $checker->assertAssignerScope($cashier, ScopeType::Branch, $branch1->id);

        expect(static fn () => $checker->assertAssignerScope($cashier, ScopeType::Branch, $branch2->id))
            ->toThrow(DomainRuleViolation::class, __('identity::errors.invalid_scope'));
    });
});

it('blocks principals from assigning disallowed template roles but allows custom roles', function (): void {
    $fixture = TwoTenantFixture::create();
    ActsAsRole::ensureTenantRbacReady($fixture->orgA);
    $checker = app(SubsetRuleChecker::class);
    $branch = $fixture->tenantA['branch1'];
    $principal = actingAsRole('principal', organization: $fixture->orgA, branch: $branch);

    inTenant($fixture->orgA, static function () use ($checker, $principal): void {
        $accountant = Role::query()->where('slug', 'accountant')->firstOrFail();

        expect(static fn () => $checker->assertPrincipalRoleLimit($principal, $accountant))
            ->toThrow(DomainRuleViolation::class);

        $custom = app(CreateCustomRole::class)->execute('Lab Assistant');
        $checker->assertPrincipalRoleLimit($principal, $custom);
    });
});

it('validates permission overrides for scope and escalation', function (): void {
    $fixture = TwoTenantFixture::create();
    $checker = app(SubsetRuleChecker::class);
    $branch = $fixture->tenantA['branch1'];
    $orgAdmin = actingAsRole('org_admin', organization: $fixture->orgA, branch: $branch);

    inTenant($fixture->orgA, static function () use ($checker, $orgAdmin, $branch): void {
        $orgScopeOnly = Permission::query()
            ->where('org_scope_only', true)
            ->where('is_deprecated', false)
            ->firstOrFail();

        expect(static fn () => $checker->assertCanGrantOverride(
            actor: $orgAdmin,
            permission: $orgScopeOnly,
            scopeType: ScopeType::Branch,
            scopeId: $branch->id,
            visibility: VisibilityLevel::Branch,
        ))->toThrow(DomainRuleViolation::class, __('identity::errors.invalid_scope'));

        $sensitiveDelete = Permission::query()->where('key', 'organization.institution.delete')->firstOrFail();

        expect(static fn () => $checker->assertCanGrantOverride(
            actor: $orgAdmin,
            permission: $sensitiveDelete,
            scopeType: ScopeType::Organization,
            scopeId: null,
            visibility: VisibilityLevel::Organization,
        ))->toThrow(DomainRuleViolation::class, __('identity::errors.escalation_denied'));
    });
});

it('rejects overlapping assignments for the same role and scope', function (): void {
    $fixture = TwoTenantFixture::create();
    ActsAsRole::ensureTenantRbacReady($fixture->orgA);
    $checker = app(SubsetRuleChecker::class);
    $branch = $fixture->tenantA['branch1'];

    inTenant($fixture->orgA, static function () use ($checker, $fixture, $branch): void {
        $user = User::factory()->inOrganization($fixture->orgA)->create();
        $role = Role::query()->where('slug', 'cashier')->firstOrFail();

        UserRoleAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'scope_type' => ScopeType::Branch,
            'scope_id' => $branch->id,
            'starts_on' => CarbonImmutable::today()->toDateString(),
            'ends_on' => CarbonImmutable::today()->addDays(10)->toDateString(),
            'assigned_by' => $user->id,
            'reason' => 'First window',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        expect(static fn () => $checker->assertNoOverlappingAssignment(
            organizationId: (int) $fixture->orgA->id,
            userId: (int) $user->id,
            roleId: (int) $role->id,
            scopeType: ScopeType::Branch,
            scopeId: $branch->id,
            startsOn: CarbonImmutable::today()->addDays(5),
            endsOn: CarbonImmutable::today()->addDays(20),
        ))->toThrow(DomainRuleViolation::class, __('identity::errors.overlapping_assignment'));

        $checker->assertNoOverlappingAssignment(
            organizationId: (int) $fixture->orgA->id,
            userId: (int) $user->id,
            roleId: (int) $role->id,
            scopeType: ScopeType::Branch,
            scopeId: $branch->id,
            startsOn: CarbonImmutable::today()->addDays(11),
            endsOn: null,
        );
    });
});

it('counts active org owners and blocks ending the last one', function (): void {
    $fixture = TwoTenantFixture::create();
    $checker = app(SubsetRuleChecker::class);
    $branch = $fixture->tenantA['branch1'];

    inTenant($fixture->orgA, static function () use ($checker, $fixture, $branch): void {
        app(SeedRoleTemplatesForOrganization::class)->execute($fixture->orgA);

        $owner = actingAsRole('org_owner', organization: $fixture->orgA, branch: $branch);
        $ownerRole = Role::query()->where('slug', 'org_owner')->firstOrFail();

        expect($checker->countActiveOrgOwners((int) $fixture->orgA->id))->toBe(1)
            ->and($checker->countActiveOrgOwners((int) $fixture->orgA->id, (int) $owner->id))->toBe(0);

        $assignment = UserRoleAssignment::query()
            ->where('user_id', $owner->id)
            ->where('role_id', $ownerRole->id)
            ->firstOrFail();

        expect(static fn () => $checker->assertNotLastOrgOwner($owner, $assignment))
            ->toThrow(DomainRuleViolation::class, __('identity::errors.last_org_owner'));
    });
});

it('resolves institution scoped permission checks via the first branch in that institution', function (): void {
    $fixture = TwoTenantFixture::create();
    $checker = app(SubsetRuleChecker::class);
    $institution = $fixture->tenantA['institution'];
    $branch = $fixture->tenantA['branch1'];
    $owner = actingAsRole('org_owner', organization: $fixture->orgA, branch: $branch);

    inTenant($fixture->orgA, static function () use ($checker, $owner, $institution): void {
        $role = Role::query()->where('slug', 'cashier')->firstOrFail();
        $role->loadMissing('rolePermissions.permission');

        $checker->assertCanAssignRole(
            actor: $owner,
            role: $role,
            scopeType: ScopeType::Institution,
            scopeId: $institution->id,
            assignmentVisibility: VisibilityLevel::Branch,
            startsOn: CarbonImmutable::today(),
        );

        expect(true)->toBeTrue();
    });
});
