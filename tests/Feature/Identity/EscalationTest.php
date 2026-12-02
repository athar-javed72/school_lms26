<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Actions\AssignRole;
use Modules\Identity\Actions\GrantPermissionOverride;
use Modules\Identity\Enums\PermissionOverrideEffect;
use Modules\Identity\Models\Permission;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;
use Tests\Support\TwoTenantFixture;

it('blocks principals from assigning accountant roles', function (): void {
    $fixture = TwoTenantFixture::create();
    $branch = $fixture->tenantA['branch1'];
    $actor = actingAsRole('principal', organization: $fixture->orgA, branch: $branch);
    $target = User::factory()->inOrganization($fixture->orgA)->create();

    inTenant($fixture->orgA, static function () use ($actor, $target, $branch, $fixture): void {
        $role = Role::query()->where('slug', 'accountant')->firstOrFail();

        expect(static fn () => app(AssignRole::class)->execute(
            actor: $actor,
            target: $target,
            role: $role,
            scopeType: ScopeType::Branch,
            scopeId: $branch->id,
            visibility: VisibilityLevel::Branch,
            startsOn: CarbonImmutable::today(),
            endsOn: null,
            reason: 'Escalation attempt',
        ))->toThrow(DomainRuleViolation::class);
    });
});

it('blocks org admins from granting overrides they lack', function (): void {
    $fixture = TwoTenantFixture::create();
    $branch = $fixture->tenantA['branch1'];
    $actor = actingAsRole('org_admin', organization: $fixture->orgA);
    $target = User::factory()->inOrganization($fixture->orgA)->create();
    $permission = Permission::query()->where('key', 'organization.institution.delete')->firstOrFail();

    inTenant($fixture->orgA, static function () use ($actor, $target, $permission, $fixture): void {
        expect(static fn () => app(GrantPermissionOverride::class)->execute(
            actor: $actor,
            target: $target,
            permission: $permission,
            effect: PermissionOverrideEffect::Grant,
            scopeType: ScopeType::Organization,
            scopeId: null,
            visibility: VisibilityLevel::Organization,
            reason: 'Attempted escalation',
        ))->toThrow(DomainRuleViolation::class, __('identity::errors.escalation_denied'));
    });
});

it('blocks users from assigning roles to themselves via SOD-07', function (): void {
    $fixture = TwoTenantFixture::create();
    $actor = actingAsRole('org_owner', organization: $fixture->orgA);

    inTenant($fixture->orgA, static function () use ($actor, $fixture): void {
        $role = Role::query()->where('slug', 'cashier')->firstOrFail();
        $branch = $fixture->tenantA['branch1'];

        expect(static fn () => app(AssignRole::class)->execute(
            actor: $actor,
            target: $actor,
            role: $role,
            scopeType: ScopeType::Branch,
            scopeId: $branch->id,
            visibility: VisibilityLevel::Branch,
            startsOn: CarbonImmutable::today(),
            endsOn: null,
            reason: 'Self assignment',
        ))->toThrow(DomainRuleViolation::class);
    });
});