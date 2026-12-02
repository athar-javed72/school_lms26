<?php

declare(strict_types=1);

namespace Tests\Support\Assertions;

use Illuminate\Database\Eloquent\Model;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Organization;
use Tests\Support\InTenant;

final class TenantAssertions
{
    public static function assertNotVisibleToOtherTenant(
        Model $record,
        Organization|int $otherOrganization,
        Branch|int|null $otherBranch = null,
    ): void {
        $modelClass = $record::class;
        $key = $record->getKey();
        $uuid = $record->getAttribute('uuid');

        $runner = static function (callable $callback) use ($otherOrganization, $otherBranch): mixed {
            if ($otherBranch !== null) {
                return InTenant::branch($otherOrganization, $otherBranch, $callback);
            }

            return InTenant::run($otherOrganization, $callback);
        };

        $runner(static function () use ($modelClass, $key, $uuid): void {
            expect($modelClass::query()->find($key))->toBeNull();
            expect($modelClass::query()->whereKey($key)->count())->toBe(0);

            if (is_string($uuid) && $uuid !== '') {
                expect($modelClass::query()->where('uuid', $uuid)->first())->toBeNull();
            }

            expect($modelClass::query()->whereKey($key)->delete())->toBe(0);
        });
    }
}

function assertNotVisibleToOtherTenant(
    Model $record,
    Organization|int $otherOrganization,
    Branch|int|null $otherBranch = null,
): void {
    TenantAssertions::assertNotVisibleToOtherTenant($record, $otherOrganization, $otherBranch);
}
