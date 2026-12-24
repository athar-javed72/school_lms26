<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Exceptions\MissingTenantContext;
use Modules\Core\Models\BulkOperation;
use Modules\Core\Models\FileAttachment;
use Modules\Core\Models\IdempotencyKey;
use Modules\Core\Models\NumberingSequence;
use Modules\Core\Models\PeriodLock;
use Modules\Core\Models\StoredFile;
use Modules\Core\Tenancy\BelongsToBranch;
use Modules\Core\Tenancy\BelongsToOrganization;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\RolePermission;
use Modules\Identity\Models\Scopes\NullableOrganizationScope;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\BranchBankAccount;
use Modules\Organization\Models\Department;
use Modules\Organization\Models\Institution;
use Modules\Organization\Models\Room;
use Modules\Organization\Models\Shift;
use Tests\Support\TwoTenantFixture;

/**
 * Discover concrete Eloquent models that use BelongsToOrganization or NullableOrganizationScope.
 *
 * @return array<class-string<Model>, array{0: class-string<Model>, 1: 'belongs'|'nullable'}>
 */
function discoverTenantScopedModels(): array
{
    /** @var array<string, array{folder: string}> $manifest */
    $manifest = require dirname(__DIR__, 4).'/config/modules.php';
    $models = [];

    foreach ($manifest as $meta) {
        $modelsDir = dirname(__DIR__, 4).'/modules/'.$meta['folder'].'/Models';
        if (! is_dir($modelsDir)) {
            continue;
        }

        foreach (new DirectoryIterator($modelsDir) as $entry) {
            if ($entry->isDot() || $entry->getExtension() !== 'php') {
                continue;
            }

            $class = 'Modules\\'.$meta['folder'].'\\Models\\'.$entry->getBasename('.php');
            if (! class_exists($class) || ! is_subclass_of($class, Model::class)) {
                continue;
            }

            $reflection = new ReflectionClass($class);
            if ($reflection->isAbstract()) {
                continue;
            }

            $usesBelongs = in_array(BelongsToOrganization::class, class_uses_recursive($class), true);
            $usesNullable = modelUsesNullableOrganizationScope($class);

            if (! $usesBelongs && ! $usesNullable) {
                continue;
            }

            $models[$class] = [$class, $usesNullable ? 'nullable' : 'belongs'];
        }
    }

    ksort($models);

    return $models;
}

/**
 * @param  class-string<Model>  $class
 */
function modelUsesNullableOrganizationScope(string $class): bool
{
    $booted = new ReflectionClass($class);
    if (! $booted->hasMethod('booted')) {
        return false;
    }

    $file = $booted->getFileName();
    if ($file === false || ! is_file($file)) {
        return false;
    }

    $contents = file_get_contents($file);
    if ($contents === false) {
        return false;
    }

    return str_contains($contents, 'NullableOrganizationScope')
        || str_contains($contents, NullableOrganizationScope::class);
}

dataset('tenantModels', static fn (): array => discoverTenantScopedModels());

it('discovers BelongsToOrganization and NullableOrganizationScope tenant models', function (): void {
    $discovered = discoverTenantScopedModels();

    expect(array_keys($discovered))->toContain(
        Institution::class,
        Branch::class,
        BranchBankAccount::class,
        Department::class,
        Shift::class,
        Room::class,
        NumberingSequence::class,
        StoredFile::class,
        FileAttachment::class,
        PeriodLock::class,
        IdempotencyKey::class,
        BulkOperation::class,
        Role::class,
        RolePermission::class,
    );

    expect($discovered[Role::class][1])->toBe('nullable')
        ->and($discovered[RolePermission::class][1])->toBe('nullable')
        ->and($discovered[Institution::class][1])->toBe('belongs');
});

it('enforces fail-closed tenant isolation, scoping, and guarded organization_id on every tenant model', function (string $modelClass, string $scopeKind): void {
    $fixture = TwoTenantFixture::create();

    $fixtureMap = [
        Institution::class => [$fixture->tenantA['institution'], $fixture->tenantB['institution']],
        Branch::class => [$fixture->tenantA['branch1'], $fixture->tenantB['branch1']],
        BranchBankAccount::class => [$fixture->tenantA['bankAccount1'], $fixture->tenantB['bankAccount1']],
        Department::class => [$fixture->tenantA['departmentOrg'], $fixture->tenantB['departmentOrg']],
        Shift::class => [$fixture->tenantA['shift1'], $fixture->tenantB['shift1']],
        Room::class => [$fixture->tenantA['room1'], $fixture->tenantB['room1']],
    ];

    if (isset($fixtureMap[$modelClass])) {
        [$recordA, $recordB] = $fixtureMap[$modelClass];
    } else {
        $recordA = inBranch($fixture->orgA, $fixture->tenantA['branch1'], static fn (): Model => $modelClass::factory()->create());
        $recordB = inBranch($fixture->orgB, $fixture->tenantB['branch1'], static fn (): Model => $modelClass::factory()->create());
    }

    $platformRecord = null;
    if ($scopeKind === 'nullable') {
        $platformRecord = Tenancy::bypass(static function () use ($modelClass): Model {
            if ($modelClass === Role::class) {
                return Role::factory()->platform()->create();
            }

            if ($modelClass === RolePermission::class) {
                $platformRole = Role::factory()->platform()->create();

                return RolePermission::factory()->create([
                    'role_id' => $platformRole->id,
                ]);
            }

            return $modelClass::factory()->create();
        }, 'Create platform-scoped isolation fixture');
    }

    // 1. Queries in A never return B rows; count, update, delete on B affect nothing
    inTenant($fixture->orgA, static function () use ($modelClass, $recordA, $recordB, $fixture, $platformRecord): void {
        $visibleIds = $modelClass::query()->pluck('id')->all();
        $updateColumn = $modelClass::UPDATED_AT ?? $modelClass::CREATED_AT;
        $updatePayload = $updateColumn !== null ? [$updateColumn => now()] : ['organization_id' => $fixture->orgA->id];

        expect($visibleIds)->toContain($recordA->getKey())
            ->not->toContain($recordB->getKey())
            ->and($modelClass::query()->find($recordB->getKey()))->toBeNull()
            ->and($modelClass::query()->whereKey($recordB->getKey())->count())->toBe(0)
            ->and($modelClass::query()->whereKey($recordB->getKey())->update($updatePayload))->toBe(0)
            ->and($modelClass::query()->whereKey($recordB->getKey())->delete())->toBe(0);

        if ($platformRecord !== null) {
            expect($visibleIds)->not->toContain($platformRecord->getKey())
                ->and($modelClass::query()->find($platformRecord->getKey()))->toBeNull();
        }

        assertNotVisibleToOtherTenant($recordA, $fixture->orgB);
    });

    // Confirm B's row is still untouched in B
    inTenant($fixture->orgB, static function () use ($modelClass, $recordB): void {
        expect($modelClass::query()->find($recordB->getKey()))->not->toBeNull();
    });

    // 2. Query without context: BelongsToOrganization fails closed; NullableOrganizationScope returns platform rows only
    Tenancy::forget();

    if ($scopeKind === 'belongs') {
        expect(static fn (): int => $modelClass::query()->count())
            ->toThrow(MissingTenantContext::class);
    } else {
        $idsWithoutContext = $modelClass::query()->pluck('id')->all();

        expect($idsWithoutContext)->not->toContain($recordA->getKey())
            ->not->toContain($recordB->getKey());

        if ($platformRecord !== null) {
            expect($idsWithoutContext)->toContain($platformRecord->getKey());
        }

        expect(
            $modelClass::query()->whereNotNull('organization_id')->count()
        )->toBe(0);
    }

    // 3. organization_id in mass assignment is guarded and ignored
    $instance = new $modelClass;
    expect($instance->isFillable('organization_id'))->toBeFalse()
        ->and($instance->isGuarded('organization_id'))->toBeTrue();

    $usesBranchTrait = in_array(BelongsToBranch::class, class_uses_recursive($modelClass), true);
    $runner = static function (callable $callback) use ($fixture, $usesBranchTrait): mixed {
        if ($usesBranchTrait) {
            return inBranch($fixture->orgA, $fixture->tenantA['branch1'], $callback);
        }

        return inTenant($fixture->orgA, $callback);
    };

    $runner(static function () use ($modelClass, $fixture, $recordA): void {
        /** @var array<string, mixed> $attributes */
        $attributes = $modelClass::factory()->raw();

        expect(static fn (): Model => $modelClass::create(array_merge($attributes, [
            'organization_id' => $fixture->orgB->id,
        ])))->toThrow(MassAssignmentException::class);

        Model::preventSilentlyDiscardingAttributes(false);

        try {
            /** @var array<string, mixed> $freshAttributes */
            $freshAttributes = $modelClass::factory()->raw();
            $created = $modelClass::create(array_merge($freshAttributes, [
                'organization_id' => $fixture->orgB->id,
            ]));

            expect((int) $created->getAttribute('organization_id'))->toBe($fixture->orgA->id);

            /** @var array<string, mixed> $unguardedAttributes */
            $unguardedAttributes = $modelClass::factory()->raw();
            $forced = Model::unguarded(static fn (): Model => $modelClass::create(array_merge($unguardedAttributes, [
                'organization_id' => $fixture->orgB->id,
            ])));

            expect((int) $forced->getAttribute('organization_id'))->toBe($fixture->orgA->id);
        } finally {
            Model::preventSilentlyDiscardingAttributes(true);
        }

        // organization_id cannot be changed on update
        expect(static function () use ($recordA, $fixture): void {
            $recordA->forceFill(['organization_id' => $fixture->orgB->id])->save();
        })->toThrow(DomainRuleViolation::class);
    });
})->with('tenantModels');

it('rejects a cross-tenant parent at the database level via composite foreign keys', function (): void {
    $fixture = TwoTenantFixture::create();

    $crossBranchRoomInsert = static function () use ($fixture): void {
        DB::table('rooms')->insert([
            'uuid' => (string) Str::ulid(),
            'organization_id' => $fixture->orgA->id,
            'branch_id' => $fixture->tenantB['branch1']->id,
            'name' => 'Cross-Tenant Room',
            'code' => 'X-FK-1',
            'type' => 'classroom',
            'capacity' => 30,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    };

    expect($crossBranchRoomInsert)->toThrow(QueryException::class);

    $crossInstitutionBranchInsert = static function () use ($fixture): void {
        DB::table('branches')->insert([
            'uuid' => (string) Str::ulid(),
            'organization_id' => $fixture->orgA->id,
            'institution_id' => $fixture->tenantB['institution']->id,
            'code' => 'X-BRN-1',
            'name' => 'Cross-Tenant Branch',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    };

    expect($crossInstitutionBranchInsert)->toThrow(QueryException::class);
});
