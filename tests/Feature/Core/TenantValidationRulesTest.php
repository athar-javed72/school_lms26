<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Validator;
use Modules\Core\Exceptions\MissingTenantContext;
use Modules\Core\Rules\BranchExists;
use Modules\Core\Rules\TenantExists;
use Modules\Core\Tenancy\Tenancy;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Institution;
use Modules\Organization\Models\Room;
use Tests\Support\TwoTenantFixture;

it('validates TenantExists within current tenant context and rejects foreign, soft-deleted, or malformed ULIDs', function (): void {
    $fixture = TwoTenantFixture::create();

    Tenancy::forget();
    $noContextValidator = Validator::make(
        ['institution_id' => $fixture->tenantA['institution']->uuid],
        ['institution_id' => [new TenantExists(Institution::class)]],
    );
    expect(static fn (): bool => $noContextValidator->fails())->toThrow(MissingTenantContext::class);

    inTenant($fixture->orgA, static function () use ($fixture): void {
        $valid = Validator::make(
            ['institution_id' => $fixture->tenantA['institution']->uuid],
            ['institution_id' => [new TenantExists(Institution::class)]],
        );
        expect($valid->fails())->toBeFalse();

        // Foreign tenant ULID is rejected
        $foreign = Validator::make(
            ['institution_id' => $fixture->tenantB['institution']->uuid],
            ['institution_id' => [new TenantExists(Institution::class)]],
        );
        expect($foreign->fails())->toBeTrue();

        // Malformed ULID is rejected
        $malformed = Validator::make(
            ['institution_id' => 'not-a-ulid'],
            ['institution_id' => [new TenantExists(Institution::class)]],
        );
        expect($malformed->fails())->toBeTrue();

        // Soft-deleted record in same tenant is rejected
        $disposable = Institution::factory()->create(['name' => 'Temp Inst']);
        $disposableUuid = $disposable->uuid;
        $disposable->delete();

        $deleted = Validator::make(
            ['institution_id' => $disposableUuid],
            ['institution_id' => [new TenantExists(Institution::class)]],
        );
        expect($deleted->fails())->toBeTrue();
    });
});

it('validates BranchExists against allowedBranchIds and rejects branches outside allowed scope or tenant', function (): void {
    $fixture = TwoTenantFixture::create();

    inBranch($fixture->orgA, $fixture->tenantA['branch1'], static function () use ($fixture): void {
        // Branch 1 is in allowedBranchIds
        $allowedBranch = Validator::make(
            ['branch_id' => $fixture->tenantA['branch1']->uuid],
            ['branch_id' => [new BranchExists]],
        );
        expect($allowedBranch->fails())->toBeFalse();

        // Branch 2 in same org is NOT in allowedBranchIds
        $disallowedSameOrg = Validator::make(
            ['branch_id' => $fixture->tenantA['branch2']->uuid],
            ['branch_id' => [new BranchExists(Branch::class)]],
        );
        expect($disallowedSameOrg->fails())->toBeTrue();

        // Branch 1 in Org B is rejected
        $foreignOrg = Validator::make(
            ['branch_id' => $fixture->tenantB['branch1']->uuid],
            ['branch_id' => [new BranchExists]],
        );
        expect($foreignOrg->fails())->toBeTrue();

        // Branch-owned model (Room) inside Branch 1 passes, Room in Branch 2 fails
        $roomInBranch1 = Validator::make(
            ['room_id' => $fixture->tenantA['room1']->uuid],
            ['room_id' => [new BranchExists(Room::class)]],
        );
        expect($roomInBranch1->fails())->toBeFalse();

        $roomInBranch2 = Validator::make(
            ['room_id' => $fixture->tenantA['room2']->uuid],
            ['room_id' => [new BranchExists(Room::class)]],
        );
        expect($roomInBranch2->fails())->toBeTrue();
    });
});
