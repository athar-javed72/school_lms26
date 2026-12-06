<?php

declare(strict_types=1);

use Modules\Organization\Enums\InstitutionCurriculum;
use Modules\Organization\Enums\InstitutionType;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\BranchBankAccount;
use Modules\Organization\Models\Shift;
use Tests\Support\TwoTenantFixture;

beforeEach(function (): void {
    ensureIdentityPermissionsSynced();
});

it('lists and updates branches through the organization screens', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    $owner = actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);
    $branch = $fixture->tenantA['branch1'];

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($owner)
        ->get("http://{$host}/app/organization/branches")
        ->assertOk()
        ->assertSee($branch->name, false);

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($owner)
        ->get("http://{$host}/app/organization/branches/{$branch->uuid}/edit")
        ->assertOk();

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($owner)
        ->put("http://{$host}/app/organization/branches/{$branch->uuid}", [
            'code' => $branch->code,
            'name' => 'Alpha Central Campus',
            'name_ur' => 'الفا مرکزی کیمپس',
            'address' => '12 Mall Road',
            'city' => 'Lahore',
            'phone' => '+92-42-1111111',
            'latitude' => '31.5204',
            'longitude' => '74.3587',
            'geofence_radius_m' => 200,
        ])
        ->assertRedirect();

    assertAudited('organization.branch.updated', $branch->fresh());

    expect($branch->fresh()->name)->toBe('Alpha Central Campus')
        ->and($branch->fresh()->geofence_radius_m)->toBe(200);
});

it('updates institutions and manages bank accounts from the app screens', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    $owner = actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);
    $institution = $fixture->tenantA['institution'];
    $branch = $fixture->tenantA['branch1'];

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($owner)
        ->get("http://{$host}/app/organization/institutions")
        ->assertOk()
        ->assertSee($institution->name, false);

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($owner)
        ->put("http://{$host}/app/organization/institutions/{$institution->uuid}", [
            'name' => 'Alpha Academy',
            'name_ur' => 'الفا اکیڈمی',
            'type' => InstitutionType::School->value,
            'curriculum' => InstitutionCurriculum::National->value,
            'registration_no' => 'REG-2026-01',
        ])
        ->assertRedirect();

    assertAudited('organization.institution.updated', $institution->fresh());

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($owner)
        ->get("http://{$host}/app/organization/bank-accounts")
        ->assertOk();

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($owner)
        ->post("http://{$host}/app/organization/bank-accounts", [
            'branch_uuid' => $branch->uuid,
            'bank_name' => 'Habib Bank',
            'bank_branch' => 'Gulberg',
            'account_title' => 'Alpha School Fees',
            'account_number' => '01234567890123',
            'iban' => 'PK36HABB0000001123456702',
            'is_default_for_vouchers' => true,
        ])
        ->assertRedirect();

    $account = BranchBankAccount::query()->where('account_number', '01234567890123')->firstOrFail();
    assertAudited('organization.bank_account.created', $account);

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($owner)
        ->put("http://{$host}/app/organization/bank-accounts/{$account->uuid}", [
            'branch_uuid' => $branch->uuid,
            'bank_name' => 'Habib Bank',
            'bank_branch' => 'Liberty',
            'account_title' => 'Alpha School Fees',
            'account_number' => '01234567890123',
            'iban' => 'PK36HABB0000001123456702',
            'is_default_for_vouchers' => true,
        ])
        ->assertRedirect();

    assertAudited('organization.bank_account.updated', $account->fresh());
});

it('walks onboarding profile and shift steps on the organization wizard', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    $owner = actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);
    $branch = $fixture->tenantA['branch1'];

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($owner)
        ->get("http://{$host}/app/organization/onboarding")
        ->assertOk();

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($owner)
        ->post("http://{$host}/app/organization/onboarding/profile", [
            'legal_name' => $fixture->orgA->legal_name,
            'display_name' => 'Alpha Schools Group',
            'display_name_ur' => 'الفا اسکولز',
            'address' => 'Model Town',
            'city' => 'Lahore',
            'phone' => '+92-42-2222222',
            'email' => 'office@alpha.test',
            'timezone' => 'Asia/Karachi',
            'currency' => 'PKR',
            'default_locale' => 'en',
            'fiscal_year_start_month' => 7,
        ])
        ->assertRedirect(route('app.organization.onboarding.show'));

    assertAudited('organization.profile.updated');

    $beforeShifts = Shift::query()->count();

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($owner)
        ->post("http://{$host}/app/organization/onboarding/shift", [
            'branch_uuid' => $branch->uuid,
            'name' => 'Evening',
            'starts_at' => '14:00',
            'ends_at' => '18:00',
            'working_days' => ['mon', 'tue', 'wed', 'thu', 'fri'],
        ])
        ->assertRedirect(route('app.organization.onboarding.show'));

    expect(Shift::query()->count())->toBe($beforeShifts + 1);
    assertAudited('organization.shift.created');
});

it('creates a branch from the branches screen when plan limits allow', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    $owner = actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);
    $institution = $fixture->tenantA['institution'];
    $before = Branch::query()->count();

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($owner)
        ->post("http://{$host}/app/organization/branches", [
            'institution_uuid' => $institution->uuid,
            'code' => 'S2',
            'name' => 'Alpha South',
            'city' => 'Lahore',
        ])
        ->assertRedirect();

    expect(Branch::query()->count())->toBe($before + 1);
});
