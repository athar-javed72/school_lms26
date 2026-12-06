<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\Artisan;
use InvalidArgumentException;
use Laravel\Fortify\Fortify;
use Modules\Core\Enums\Portal;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Actions\SeedRoleTemplatesForOrganization;
use Modules\Identity\Definitions\RoleTemplates;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserRoleAssignment;
use Modules\Identity\Services\IdentityBranchAccessResolver;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Institution;
use Modules\Organization\Models\Organization;

final class ActsAsRole
{
    private static bool $permissionsSynced = false;

    /**
     * @var list<int>
     */
    private static array $seededOrganizationIds = [];

    /**
     * Create (or reuse) a user with a single active template role assignment and authenticate as them.
     */
    public static function perform(
        string $roleSlug,
        Organization|int $organization,
        Branch|int|null $branch = null,
        Institution|int|null $institution = null,
        ?User $user = null,
    ): User {
        $organizationId = $organization instanceof Organization ? (int) $organization->id : $organization;

        self::ensureTenantRbacReady($organization);

        inTenant($organization, static function () use ($organizationId, $roleSlug, $branch, $institution, &$user): void {

            $template = self::resolveTemplate($roleSlug);

            $role = Role::query()->where('slug', $roleSlug)->firstOrFail();

            [$scopeType, $scopeId] = self::resolveScope($template['default_scope_type'], $branch, $institution, $organizationId);

            if ($user === null) {
                $user = User::factory()->inOrganization($organizationId)->create();
            }

            UserRoleAssignment::query()->create([
                'user_id' => $user->id,
                'role_id' => $role->id,
                'scope_type' => $scopeType,
                'scope_id' => $scopeId,
                'visibility' => null,
                'starts_on' => now()->toDateString(),
                'ends_on' => null,
                'assigned_by' => $user->id,
                'reason' => 'Test role assignment',
                'created_by' => $user->id,
                'updated_by' => $user->id,
            ]);

            if ($branch !== null) {
                $branchId = $branch instanceof Branch ? (int) $branch->id : (int) $branch;
                $user->forceFill(['preferred_branch_id' => $branchId])->save();
            }
        });

        $user = $user ?? throw new InvalidArgumentException('User was not created.');

        Tenancy::actAs($organization, $branch);

        $context = Tenancy::current();
        $context->portal = Portal::App->value;

        /** @var IdentityBranchAccessResolver $branchAccess */
        $branchAccess = app(IdentityBranchAccessResolver::class);
        $context->allowedBranchIds = $branchAccess->allowedBranchIds($user);
        $context->institutionIds = $branchAccess->allowedInstitutionIds($user);
        $context->userId = (int) $user->id;

        if ($branch !== null) {
            $context->activeBranchId = $branch instanceof Branch ? (int) $branch->id : (int) $branch;
        } elseif ($context->allowedBranchIds !== []) {
            $context->activeBranchId = $user->preferred_branch_id ?? $context->allowedBranchIds[0];
        }

        // Sensitive-permission roles require confirmed 2FA (DEC-63). Enrol a Fortify-encrypted
        // test secret and mark the session so portal middleware does not redirect to setup/challenge.
        if (($user->attributes['two_factor_secret'] ?? null) === null) {
            $encrypter = Fortify::currentEncrypter();
            $user->forceFill([
                'two_factor_secret' => $encrypter->encrypt('test-two-factor-secret'),
                'two_factor_recovery_codes' => $encrypter->encrypt(json_encode(['RECOVERY-TEST-1'], JSON_THROW_ON_ERROR)),
                'two_factor_confirmed_at' => now(),
            ])->save();
            $user->refresh();
        }

        test()->withSession(['auth.two_factor_confirmed' => true])->actingAs($user);

        return $user;
    }

    /**
     * Clear process-local caches between RefreshDatabase transactions.
     */
    public static function reset(): void
    {
        self::$permissionsSynced = false;
        self::$seededOrganizationIds = [];
    }

    public static function ensurePermissionsSynced(): void
    {
        if (self::$permissionsSynced) {
            return;
        }

        Artisan::call('identity:sync-permissions');
        self::$permissionsSynced = true;
    }

    public static function ensureTenantRbacReady(Organization|int $organization): void
    {
        $organizationId = $organization instanceof Organization ? (int) $organization->id : $organization;

        self::ensurePermissionsSynced();

        if (in_array($organizationId, self::$seededOrganizationIds, true)) {
            return;
        }

        inTenant($organization, static function () use ($organization): void {
            app(SeedRoleTemplatesForOrganization::class)->execute($organization);
            Artisan::call('identity:sync-permissions');
        });

        self::$seededOrganizationIds[] = $organizationId;
    }

    /**
     * @return array{
     *     slug: string,
     *     default_scope_type: ScopeType,
     *     portal: Portal
     * }
     */
    private static function resolveTemplate(string $roleSlug): array
    {
        foreach (RoleTemplates::tenant() as $template) {
            if ($template['slug'] === $roleSlug) {
                return $template;
            }
        }

        throw new InvalidArgumentException("Unknown tenant template role slug [{$roleSlug}].");
    }

    /**
     * @return array{0: ScopeType, 1: int|null}
     */
    private static function resolveScope(
        ScopeType $defaultScopeType,
        Branch|int|null $branch,
        Institution|int|null $institution,
        int $organizationId,
    ): array {
        return match ($defaultScopeType) {
            ScopeType::Organization => [ScopeType::Organization, null],
            ScopeType::Branch => [
                ScopeType::Branch,
                $branch instanceof Branch ? (int) $branch->id : ($branch !== null ? (int) $branch : throw new InvalidArgumentException(
                    'Branch is required for branch-scoped template roles.',
                )),
            ],
            ScopeType::Institution => [
                ScopeType::Institution,
                $institution instanceof Institution ? (int) $institution->id : ($institution !== null ? (int) $institution : throw new InvalidArgumentException(
                    'Institution is required for institution-scoped template roles.',
                )),
            ],
        };
    }
}
