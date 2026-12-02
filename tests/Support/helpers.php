<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Testing\TestResponse;
use Modules\Audit\Models\AuditLog;
use Modules\Identity\Models\User;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Institution;
use Modules\Organization\Models\Organization;
use Tests\Support\ActsAsRole;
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

if (! function_exists('actingAsRole')) {
    function actingAsRole(
        string $roleSlug,
        Organization|int $organization,
        Branch|int|null $branch = null,
        Institution|int|null $institution = null,
        ?User $user = null,
    ): User {
        return ActsAsRole::perform($roleSlug, $organization, $branch, $institution, $user);
    }
}

if (! function_exists('ensureIdentityPermissionsSynced')) {
    function ensureIdentityPermissionsSynced(): void
    {
        Artisan::call('identity:sync-permissions');
    }
}

if (! function_exists('postLogin')) {
    /**
     * POST to the tenant or platform sign-in form (session must already hold a CSRF token).
     */
    function postLogin(
        TestCase $test,
        string $host,
        string $identifier,
        string $password = 'Password123!',
        bool $remember = false,
    ): TestResponse {
        return $test->post("http://{$host}/login", [
            'identifier' => $identifier,
            'password' => $password,
            'remember' => $remember,
        ]);
    }
}
