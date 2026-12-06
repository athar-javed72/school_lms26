<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Testing\TestResponse;
use Laravel\Fortify\Fortify;
use Modules\Audit\Models\AuditLog;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Models\PlatformUserRole;
use Modules\Identity\Models\Role;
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

if (! function_exists('platformSuperAdmin')) {
    function platformSuperAdmin(): User
    {
        static $user = null;

        if ($user instanceof User) {
            $stillThere = Tenancy::bypass(
                static fn () => User::query()->whereKey($user->id)->exists(),
                'Confirm cached platform super admin',
            );
            if ($stillThere) {
                return $user;
            }
        }

        ActsAsRole::ensurePermissionsSynced();

        $user = Tenancy::bypass(static function (): User {
            $role = Role::query()->withoutGlobalScopes()->where('slug', 'platform_super_admin')->first();
            if (! $role instanceof Role) {
                Artisan::call('identity:sync-permissions');
                $role = Role::query()->withoutGlobalScopes()->where('slug', 'platform_super_admin')->firstOrFail();
            }
            $encrypter = Fortify::currentEncrypter();
            $created = User::factory()->platformUser()->create([
                'must_change_password' => false,
                'two_factor_secret' => $encrypter->encrypt('test-two-factor-secret'),
                'two_factor_recovery_codes' => $encrypter->encrypt(json_encode(['RECOVERY-TEST-1'], JSON_THROW_ON_ERROR)),
                'two_factor_confirmed_at' => now(),
            ]);

            PlatformUserRole::query()->create([
                'user_id' => $created->id,
                'role_id' => $role->id,
                'assigned_by' => $created->id,
                'reason' => 'Platform super admin fixture',
                'created_at' => now(),
            ]);

            return $created;
        }, 'platform super admin fixture');

        return $user;
    }
}
