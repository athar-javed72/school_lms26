<?php

declare(strict_types=1);

use Modules\Organization\Actions\SaveBranchBankAccount;
use Modules\Organization\Actions\SaveShift;
use Modules\Organization\Actions\UpdateBranch;
use Modules\Organization\Actions\UpdateInstitution;
use Modules\Organization\Enums\InstitutionCurriculum;
use Modules\Organization\Enums\InstitutionType;
use Modules\Organization\Models\BranchBankAccount;
use Modules\Organization\Models\Shift;
use Tests\Support\TwoTenantFixture;

it('updates institutions and branches with audit entries', function (): void {
    $fixture = TwoTenantFixture::create();
    actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);

    $institution = $fixture->tenantA['institution'];
    $branch = $fixture->tenantA['branch1'];

    inTenant($fixture->orgA, static function () use ($institution, $branch): void {
        $updatedInstitution = app(UpdateInstitution::class)->execute(
            institution: $institution,
            name: 'Updated Alpha School',
            nameUr: 'الفا اسکول',
            type: InstitutionType::School,
            curriculum: InstitutionCurriculum::National,
            registrationNo: 'REG-ALPHA-1',
        );

        expect($updatedInstitution->name)->toBe('Updated Alpha School')
            ->and($updatedInstitution->registration_no)->toBe('REG-ALPHA-1');
        assertAudited('organization.institution.updated', $updatedInstitution);

        $updatedBranch = app(UpdateBranch::class)->execute(
            branch: $branch,
            code: $branch->code,
            name: 'Updated Main Campus',
            nameUr: 'مرکزی کیمپس',
            address: 'Mall Road',
            city: 'Lahore',
            phone: '+924211111111',
            latitude: '31.5204',
            longitude: '74.3587',
            geofenceRadiusM: 150,
        );

        expect($updatedBranch->name)->toBe('Updated Main Campus')
            ->and($updatedBranch->city)->toBe('Lahore')
            ->and((int) $updatedBranch->geofence_radius_m)->toBe(150);
        assertAudited('organization.branch.updated', $updatedBranch);
    });
});

it('saves shifts and branch bank accounts with audit entries', function (): void {
    $fixture = TwoTenantFixture::create();
    actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);
    $branch = $fixture->tenantA['branch1'];

    inTenant($fixture->orgA, static function () use ($branch): void {
        $shift = app(SaveShift::class)->execute(
            shift: null,
            branch: $branch,
            name: 'Afternoon',
            nameUr: 'دوپہر',
            startsAt: '13:30',
            endsAt: '18:00',
            workingDays: ['mon', 'tue', 'wed', 'thu', 'fri'],
            isDefault: false,
        );

        expect($shift)->toBeInstanceOf(Shift::class)
            ->and($shift->name)->toBe('Afternoon')
            ->and($shift->is_default)->toBeFalse();
        assertAudited('organization.shift.created', $shift);

        $account = app(SaveBranchBankAccount::class)->execute(
            account: null,
            branch: $branch,
            bankName: 'HBL',
            bankBranch: 'Mall Road',
            accountTitle: 'Alpha School Fee Account',
            accountNumber: '1234567890123',
            iban: 'PK12HABB0000001234567890',
            isDefault: true,
        );

        expect($account)->toBeInstanceOf(BranchBankAccount::class)
            ->and($account->bank_name)->toBe('HBL')
            ->and($account->is_default_for_vouchers)->toBeTrue();
        assertAudited('organization.bank_account.created', $account);
    });
});
