<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Modules\Audit\Models\AuditLog;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Organization;
use Tests\Support\Assertions\AuditAssertions;
use Tests\Support\Assertions\TenantAssertions;
use Tests\Support\InTenant;

require_once __DIR__.'/Assertions/AuditAssertions.php';
require_once __DIR__.'/Assertions/TenantAssertions.php';

if (! function_exists('inTenant')) {
    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    function inTenant(Organization|int $organization, callable $callback): mixed
    {
        return InTenant::run($organization, $callback);
    }
}

if (! function_exists('inBranch')) {
    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    function inBranch(Organization|int $organization, Branch|int $branch, callable $callback): mixed
    {
        return InTenant::branch($organization, $branch, $callback);
    }
}

if (! function_exists('assertNotVisibleToOtherTenant')) {
    function assertNotVisibleToOtherTenant(
        Model $record,
        Organization|int $otherOrganization,
        Branch|int|null $otherBranch = null,
    ): void {
        TenantAssertions::assertNotVisibleToOtherTenant($record, $otherOrganization, $otherBranch);
    }
}

if (! function_exists('assertAudited')) {
    function assertAudited(
        string $action,
        ?Model $model = null,
        ?string $reason = null,
    ): AuditLog {
        return AuditAssertions::assertAudited($action, $model, $reason);
    }
}
