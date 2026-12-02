<?php

declare(strict_types=1);

use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;
use Modules\Organization\Enums\RoomType;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Institution;
use Modules\Organization\Models\Organization;
use Modules\Organization\Models\Room;
use Tests\Support\TwoTenantFixture;

it('rejects BelongsToBranch creation without an active branch using core.select_branch_first', function (): void {
    $fixture = TwoTenantFixture::create();

    inTenant($fixture->orgA, static function (): void {
        expect(Tenancy::current()->isAllBranchesMode())->toBeTrue();

        try {
            Room::query()->create([
                'name' => 'Orphan Room',
                'code' => 'ORPHAN-1',
                'type' => RoomType::Classroom,
                'capacity' => 30,
                'is_active' => true,
            ]);
            test()->fail('Expected DomainRuleViolation core.select_branch_first');
        } catch (DomainRuleViolation $e) {
            expect($e->errorCode())->toBe('core.select_branch_first');
        }
    });
});

it('rejects BelongsToBranch creation when explicit branch_id is outside allowedBranchIds', function (): void {
    $fixture = TwoTenantFixture::create();

    inBranch($fixture->orgA, $fixture->tenantA['branch1'], static function () use ($fixture): void {
        $room = new Room([
            'name' => 'Cross Branch Room',
            'code' => 'XB-1',
            'type' => RoomType::Lab,
            'capacity' => 25,
            'is_active' => true,
        ]);
        $room->branch_id = $fixture->tenantA['branch2']->id;

        try {
            $room->save();
            test()->fail('Expected DomainRuleViolation core.branch_not_allowed');
        } catch (DomainRuleViolation $e) {
            expect($e->errorCode())->toBe('core.branch_not_allowed');
        }

        // Cross-tenant branch id is also rejected
        $foreignRoom = new Room([
            'name' => 'Foreign Tenant Room',
            'code' => 'FT-1',
            'type' => RoomType::Classroom,
            'capacity' => 20,
            'is_active' => true,
        ]);
        $foreignRoom->branch_id = $fixture->tenantB['branch1']->id;

        try {
            $foreignRoom->save();
            test()->fail('Expected DomainRuleViolation core.branch_not_allowed');
        } catch (DomainRuleViolation $e) {
            expect($e->errorCode())->toBe('core.branch_not_allowed');
        }
    });
});

it('enforces AllowedBranchesScope, empty allowed branches, and immutable branch_id/organization_id/institution_id', function (): void {
    $fixture = TwoTenantFixture::create();

    // Branch 1 user sees only Branch 1 rooms, not Branch 2 rooms
    inBranch($fixture->orgA, $fixture->tenantA['branch1'], static function () use ($fixture): void {
        $codes = Room::query()->pluck('code')->all();
        expect($codes)->toBe(['R101'])
            ->and(Room::query()->find($fixture->tenantA['room2']->id))->toBeNull();
    });

    // Multi-branch user sees both allowed branches and can narrow via forActiveBranch()
    Tenancy::actAs($fixture->orgA, $fixture->tenantA['branch1'], [
        $fixture->tenantA['branch1']->id,
        $fixture->tenantA['branch2']->id,
    ]);

    expect(Room::query()->pluck('code')->sort()->values()->all())->toBe(['R101', 'R201'])
        ->and(Room::query()->forActiveBranch()->pluck('code')->all())->toBe(['R101']);

    // Empty allowedBranchIds returns 0 rows
    Tenancy::actAs($fixture->orgA, null, []);
    expect(Room::query()->count())->toBe(0);

    // branch_id, organization_id, and branch.institution_id are immutable after create
    inBranch($fixture->orgA, $fixture->tenantA['branch1'], static function () use ($fixture): void {
        $room = $fixture->tenantA['room1']->fresh();
        expect($room)->not->toBeNull();
        $room->branch_id = $fixture->tenantA['branch2']->id;

        try {
            $room->save();
            test()->fail('Expected DomainRuleViolation core.branch_immutable');
        } catch (DomainRuleViolation $e) {
            expect($e->errorCode())->toBe('core.branch_immutable');
        }

        $roomOrgTest = $fixture->tenantA['room1']->fresh();
        $roomOrgTest->organization_id = $fixture->orgB->id;

        try {
            $roomOrgTest->save();
            test()->fail('Expected DomainRuleViolation core.organization_immutable');
        } catch (DomainRuleViolation $e) {
            expect($e->errorCode())->toBe('core.organization_immutable');
        }
    });

    inTenant($fixture->orgA, static function () use ($fixture): void {
        $otherInst = Institution::factory()->create(['name' => 'Second Inst']);
        $branch = $fixture->tenantA['branch1']->fresh();
        $branch->institution_id = $otherInst->id;

        try {
            $branch->save();
            test()->fail('Expected DomainRuleViolation organization.branch_institution_immutable');
        } catch (DomainRuleViolation $e) {
            expect($e->errorCode())->toBe('organization.branch_institution_immutable');
        }
    });

    Tenancy::forget();
});

it('builds Organization with Institution and Branch via factory helpers and restores clean context', function (): void {
    Tenancy::forget();

    $organization = Organization::factory()
        ->withInstitution(['name' => 'Lahore Grammar'])
        ->withBranch(['name' => 'Gulberg Campus'])
        ->create();

    expect(Tenancy::current()->hasOrganization())->toBeFalse();

    inTenant($organization, static function () use ($organization): void {
        expect($organization->institutions()->count())->toBe(1)
            ->and($organization->branches()->count())->toBe(1)
            ->and($organization->institutions()->first()?->name)->toBe('Lahore Grammar')
            ->and($organization->branches()->first()?->name)->toBe('Gulberg Campus');
    });
});
