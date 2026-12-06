<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Modules\Core\Enums\Portal;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Actions\CreateCustomRole;
use Modules\Identity\Actions\ResetRoleToTemplate;
use Modules\Identity\Actions\UpdateRolePermissions;
use Modules\Identity\Models\Permission;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\RolePermission;
use Tests\Support\ActsAsRole;
use Tests\Support\TwoTenantFixture;

beforeEach(function (): void {
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-02 10:00:00', 'Asia/Karachi'));
    ensureIdentityPermissionsSynced();
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('resets a customized template role, writes audit, and leaves custom roles intact', function (): void {
    $fixture = TwoTenantFixture::create();
    ActsAsRole::ensureTenantRbacReady($fixture->orgA);

    inTenant($fixture->orgA, static function (): void {
        $custom = app(CreateCustomRole::class)->execute('Desk Attendant');
        $cashier = Role::query()->where('slug', 'cashier')->firstOrFail();
        $permission = Permission::query()->where('portal', Portal::App)->where('is_deprecated', false)->firstOrFail();

        app(UpdateRolePermissions::class)->execute($cashier, [
            $permission->id => VisibilityLevel::Organization,
        ], 'Customize cashier before reset');

        $beforeCustomCount = RolePermission::query()->where('role_id', $custom->id)->count();

        $reset = app(ResetRoleToTemplate::class)->execute($cashier, 'Restore the cashier template after a mistaken edit');

        expect($reset->is_customized)->toBeFalse()
            ->and(Role::query()->whereKey($custom->id)->exists())->toBeTrue()
            ->and(RolePermission::query()->where('role_id', $custom->id)->count())->toBe($beforeCustomCount);

        assertAudited('identity.role.template_reset', $reset, 'Restore the cashier template after a mistaken edit');
    });
});

it('refuses to reset locked roles', function (): void {
    $fixture = TwoTenantFixture::create();
    ActsAsRole::ensureTenantRbacReady($fixture->orgA);

    inTenant($fixture->orgA, static function (): void {
        $locked = Role::query()->where('slug', 'org_owner')->firstOrFail();
        expect($locked->is_locked)->toBeTrue();

        expect(static fn () => app(ResetRoleToTemplate::class)->execute($locked, 'Attempt to reset locked owner'))
            ->toThrow(DomainRuleViolation::class, __('identity::errors.locked_role'));
    });
});

it('restores the org_owner template permission set for unlocked clones', function (): void {
    $fixture = TwoTenantFixture::create();
    ActsAsRole::ensureTenantRbacReady($fixture->orgA);

    inTenant($fixture->orgA, static function (): void {
        $ownerTemplate = Role::query()->where('slug', 'org_owner')->firstOrFail();
        $clone = app(CreateCustomRole::class)->execute('Owner Desk', template: $ownerTemplate);

        expect($clone->template_slug)->toBe('org_owner')
            ->and($clone->is_locked)->toBeFalse();

        // Shrink permissions so the reset has work to do.
        RolePermission::query()->where('role_id', $clone->id)->limit(5)->delete();
        $clone->forceFill(['is_customized' => true])->save();

        $appPermissionCount = Permission::query()
            ->where('portal', Portal::App)
            ->where('is_deprecated', false)
            ->count();

        $reset = app(ResetRoleToTemplate::class)->execute($clone, 'Reset owner-template clone to the full app set');

        expect($reset->is_customized)->toBeFalse()
            ->and($reset->rolePermissions()->count())->toBe($appPermissionCount);

        assertAudited('identity.role.template_reset', $reset);
    });
});
