<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Context;
use Modules\Core\Contracts\Tenancy\ResolvedTenant;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Exceptions\MissingTenantContext;
use Modules\Core\Tenancy\Tenancy;
use Modules\Organization\Enums\OrganizationStatus;
use Modules\Organization\Enums\RoomType;
use Modules\Organization\Models\Room;
use Tests\Support\TwoTenantFixture;
use Tests\TestCase;

uses(TestCase::class);
uses(RefreshDatabase::class);

it('activates tenant context from ids, models, ResolvedTenant and branch objects', function (): void {
    $fixture = TwoTenantFixture::create();
    $org = $fixture->orgA;
    $branch = $fixture->tenantA['branch1'];
    $otherBranch = $fixture->tenantA['branch2'];

    $fromInt = Tenancy::actAs($org->id, $branch->id);
    expect($fromInt->organizationId)->toBe($org->id)
        ->and($fromInt->activeBranchId)->toBe($branch->id)
        ->and($fromInt->allowedBranchIds)->toBe([$branch->id]);

    $fromModel = Tenancy::actAs($org, $branch);
    expect($fromModel->organizationId)->toBe($org->id)
        ->and($fromModel->organizationUuid)->toBe($org->uuid)
        ->and($fromModel->timezone)->toBe($org->timezone)
        ->and($fromModel->locale)->toBe($org->default_locale)
        ->and($fromModel->activeBranchId)->toBe($branch->id)
        ->and($fromModel->allowedBranchIds)->toBe([$branch->id]);

    $resolved = new ResolvedTenant(
        organizationId: $org->id,
        organizationUuid: $org->uuid,
        slug: $org->slug,
        status: 'suspended',
        timezone: 'Asia/Karachi',
        locale: 'ur',
    );
    $fromResolved = Tenancy::actAs($resolved, $branch->id, [$branch->id]);
    expect($fromResolved->readOnly)->toBeTrue()
        ->and($fromResolved->timezone)->toBe('Asia/Karachi')
        ->and($fromResolved->locale)->toBe('ur')
        ->and($fromResolved->allowedBranchIds)->toBe([$branch->id]);

    // Branch not already in allowed list is appended.
    $appended = Tenancy::actAs($org->id, $otherBranch->id, [$branch->id]);
    expect($appended->allowedBranchIds)->toContain($branch->id)
        ->and($appended->allowedBranchIds)->toContain($otherBranch->id);

    // No branch resolves organization branch ids from the database.
    $allBranches = Tenancy::actAs($org);
    expect($allBranches->activeBranchId)->toBeNull()
        ->and($allBranches->allowedBranchIds)->toContain($branch->id)
        ->and($allBranches->allowedBranchIds)->toContain($otherBranch->id);

    Tenancy::forget();
    expect(Context::get('organization_id'))->toBeNull()
        ->and(Tenancy::isBypassed())->toBeFalse();
});

it('rejects invalid organization and branch inputs for Tenancy::actAs', function (): void {
    expect(static fn () => Tenancy::actAs(0))->toThrow(InvalidArgumentException::class)
        ->and(static fn () => Tenancy::actAs(-1))->toThrow(InvalidArgumentException::class)
        ->and(static fn () => Tenancy::actAs((object) ['id' => 'x']))->toThrow(InvalidArgumentException::class)
        ->and(static fn () => Tenancy::actAs(1, (object) ['name' => 'no-id']))->toThrow(InvalidArgumentException::class);

    $org = new class
    {
        public int $id = 0;
    };
    expect(static fn () => Tenancy::actAs($org))->toThrow(InvalidArgumentException::class);
});

it('marks suspended organization models as read-only and forgets when unbound', function (): void {
    $fixture = TwoTenantFixture::create();
    $org = $fixture->orgA;
    $org->forceFill(['status' => OrganizationStatus::Suspended])->save();

    $context = Tenancy::actAs($org->fresh());
    expect($context->readOnly)->toBeTrue();

    Tenancy::forget();

    // isBypassed is false when TenantContext is unbound after container reset style checks.
    expect(Tenancy::isBypassed())->toBeFalse();
});

it('enforces branch create and update rules including bypass and empty allowed list', function (): void {
    $fixture = TwoTenantFixture::create();
    $org = $fixture->orgA;
    $branch = $fixture->tenantA['branch1'];
    $other = $fixture->tenantA['branch2'];

    Tenancy::actAs($org, $branch);

    $room = Room::factory()->create([
        'name' => 'Coverage Room A',
        'code' => 'CR-A',
    ]);
    expect($room->branch_id)->toBe($branch->id)
        ->and($room->organization_id)->toBe($org->id);

    expect(static function () use ($room, $other): void {
        $room->branch_id = $other->id;
        $room->save();
    })->toThrow(DomainRuleViolation::class);

    // Creating with an explicit disallowed branch fails.
    expect(static function () use ($other): void {
        Room::factory()->create([
            'name' => 'Bad Branch',
            'code' => 'CR-BAD',
            'branch_id' => $other->id,
        ]);
    })->toThrow(DomainRuleViolation::class);

    // No active branch rejects create.
    Tenancy::actAs($org);
    expect(static function (): void {
        Room::factory()->create([
            'name' => 'No Branch',
            'code' => 'CR-NB',
        ]);
    })->toThrow(DomainRuleViolation::class);

    // Empty allowed branches scope returns no rows.
    $context = Tenancy::actAs($org, $branch);
    $context->allowedBranchIds = [];
    expect(Room::query()->count())->toBe(0);

    // Bypass without active branch and without explicit branch_id fails.
    Tenancy::actAs($org);
    expect(static function (): void {
        Tenancy::bypass(static function (): void {
            Room::factory()->create([
                'name' => 'Bypass Fail',
                'code' => 'CR-BF',
            ]);
        }, 'coverage bypass create without branch');
    })->toThrow(DomainRuleViolation::class);

    // Bypass with active branch sets branch_id.
    Tenancy::actAs($org, $branch);
    $bypassed = Tenancy::bypass(static function () use ($org): Room {
        return Room::factory()->create([
            'organization_id' => $org->id,
            'name' => 'Bypass Room',
            'code' => 'CR-BY',
        ]);
    }, 'coverage bypass create with branch');
    expect($bypassed->branch_id)->toBe($branch->id);

    // forActiveBranch scope narrows results.
    Tenancy::actAs($org, $branch);
    expect(Room::query()->forActiveBranch()->whereKey($bypassed->id)->exists())->toBeTrue();

    Tenancy::actAs($org, $other);
    expect(Room::query()->forActiveBranch()->whereKey($bypassed->id)->exists())->toBeFalse();

    Tenancy::bypass(static function () use ($bypassed): void {
        expect(Room::query()->forActiveBranch()->whereKey($bypassed->id)->exists())->toBeTrue();
    }, 'coverage forActiveBranch bypass');

    Tenancy::forget();
});

it('enforces organization immutability and fillable stripping', function (): void {
    $fixture = TwoTenantFixture::create();
    $orgA = $fixture->orgA;
    $orgB = $fixture->orgB;
    $branch = $fixture->tenantA['branch1'];

    Tenancy::actAs($orgA, $branch);
    $room = Room::factory()->create([
        'name' => 'Org Immutable',
        'code' => 'CR-OI',
    ]);

    expect(static function () use ($room, $orgB): void {
        $room->organization_id = $orgB->id;
        $room->save();
    })->toThrow(DomainRuleViolation::class);

    // Bypass create with null organization_id sets it from context.
    Tenancy::actAs($orgA, $branch);
    $underBypass = Tenancy::bypass(static function () use ($orgA): Room {
        $model = new Room;
        $model->forceFill([
            'name' => 'Bypass Set Org',
            'code' => 'CR-BSO',
            'type' => RoomType::Classroom,
            'capacity' => 20,
            'is_active' => true,
        ]);
        $model->save();

        expect($model->organization_id)->toBe($orgA->id);

        return $model;
    }, 'coverage belongsToOrganization bypass create');

    expect($underBypass->organization_id)->toBe($orgA->id);

    $roomProbe = new Room;
    $fillable = new ReflectionProperty(Room::class, 'fillable');
    $fillable->setAccessible(true);
    $fillable->setValue($roomProbe, ['organization_id', 'branch_id', 'name']);
    $roomProbe->initializeBelongsToOrganization();
    $roomProbe->initializeBelongsToBranch();
    expect($roomProbe->getFillable())->toBe(['name'])
        ->and(in_array('organization_id', $roomProbe->getGuarded(), true))->toBeTrue()
        ->and(in_array('branch_id', $roomProbe->getGuarded(), true))->toBeTrue();

    Tenancy::forget();
});

it('throws MissingTenantContext when querying branch models without tenant context', function (): void {
    Tenancy::forget();

    expect(static fn () => Room::query()->count())->toThrow(MissingTenantContext::class);
});
