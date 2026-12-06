<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Actions\UpdateUser;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Tests\Support\TwoTenantFixture;

beforeEach(function (): void {
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-02 10:00:00', 'Asia/Karachi'));
    ensureIdentityPermissionsSynced();
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('updates name_ur locale and returns early when attributes are empty', function (): void {
    $fixture = TwoTenantFixture::create();
    $branch = $fixture->tenantA['branch1'];
    $staff = User::factory()->inOrganization($fixture->orgA)->create([
        'name' => 'Staff Member',
        'name_ur' => null,
        'locale' => 'en',
    ]);

    inTenant($fixture->orgA, static function () use ($staff, $branch): void {
        $unchanged = app(UpdateUser::class)->execute($staff, []);
        expect($unchanged->wasChanged())->toBeFalse();

        $updated = app(UpdateUser::class)->execute($staff, [
            'name_ur' => 'عملہ',
            'locale' => 'ur',
            'preferred_branch_id' => $branch->id,
        ]);

        expect($updated->name_ur)->toBe('عملہ')
            ->and($updated->locale)->toBe('ur')
            ->and($updated->preferred_branch_id)->toBe($branch->id);

        assertAudited('identity.user.updated', $updated);
    });
});

it('requires a reason when changing protected fields on an active org owner and allows with reason', function (): void {
    $fixture = TwoTenantFixture::create();
    $branch = $fixture->tenantA['branch1'];
    $owner = actingAsRole('org_owner', organization: $fixture->orgA, branch: $branch);

    inTenant($fixture->orgA, static function () use ($owner): void {
        expect(static fn () => app(UpdateUser::class)->execute($owner, [
            'username' => 'owner_renamed',
        ]))->toThrow(DomainRuleViolation::class, __('identity::errors.protected_user_reason'));

        expect(static fn () => app(UpdateUser::class)->execute($owner, [
            'status' => UserStatus::Inactive->value,
        ], 'short'))->toThrow(DomainRuleViolation::class, __('identity::errors.protected_user_reason'));

        $updated = app(UpdateUser::class)->execute($owner, [
            'username' => 'owner_renamed',
            'email' => 'owner-renamed@alpha.darsora.test',
            'mobile' => '03001234999',
        ], 'Owner identifiers updated after legal name change');

        expect($updated->username)->toBe('owner_renamed')
            ->and($updated->email)->toBe('owner-renamed@alpha.darsora.test')
            ->and($updated->mobile_e164)->toBe('+923001234999');

        assertAudited('identity.user.updated', $updated, 'Owner identifiers updated after legal name change');
    });
});

it('allows protected field updates on non-owner staff without a reason', function (): void {
    $fixture = TwoTenantFixture::create();
    $staff = User::factory()->inOrganization($fixture->orgA)->create([
        'email' => 'staff-update@alpha.darsora.test',
        'username' => 'staff_update',
    ]);

    inTenant($fixture->orgA, static function () use ($staff): void {
        $updated = app(UpdateUser::class)->execute($staff, [
            'email' => 'staff-updated@alpha.darsora.test',
            'username' => 'staff_updated',
            'mobile_e164' => '+923009876543',
        ]);

        expect($updated->email)->toBe('staff-updated@alpha.darsora.test')
            ->and($updated->username)->toBe('staff_updated')
            ->and($updated->mobile_e164)->toBe('+923009876543');

        assertAudited('identity.user.updated', $updated);
    });
});
