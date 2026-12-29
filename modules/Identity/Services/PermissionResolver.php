<?php

declare(strict_types=1);

namespace Modules\Identity\Services;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Modules\Core\Contracts\Authorization\PermissionChecker;
use Modules\Core\Contracts\EntitlementChecker;
use Modules\Core\Enums\Portal;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Core\Support\Authorization\AssignedScopeRegistry;
use Modules\Core\Support\Authorization\InstitutionScope;
use Modules\Core\Support\TenantCache;
use Modules\Core\Tenancy\Tenancy;
use Modules\Core\Tenancy\TenantContext;
use Modules\Identity\Enums\PermissionOverrideEffect;
use Modules\Identity\Models\Permission;
use Modules\Identity\Models\PlatformUserRole;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserPermissionOverride;
use Modules\Identity\Models\UserRoleAssignment;
use Modules\Organization\Models\Branch;

final class PermissionResolver implements PermissionChecker
{
    private const ORG_BUCKET = '_org';

    private const INSTITUTION_BUCKET_PREFIX = 'inst:';

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly TenantCache $tenantCache,
        private readonly CacheRepository $cache,
        private readonly EntitlementChecker $entitlements,
        private readonly PermissionCache $permissionCache,
        private readonly AssignedScopeRegistry $assignedScopes,
    ) {}

    public function can(
        Authenticatable $user,
        string $key,
        ?int $branchId = null,
        ?object $record = null,
    ): bool {
        if ($record !== null) {
            $institutionScope = new InstitutionScope($this, $this->assignedScopes);
            if ($institutionScope->isInstitutionOnlyRecord($record)) {
                if (! $user instanceof User || $user->organization_id === null) {
                    return false;
                }

                if ($this->attributeInt($record, 'organization_id') !== (int) $user->organization_id) {
                    return false;
                }

                return $institutionScope->allowsRecord($user, $key, $record);
            }
        }

        $visibility = $this->visibility($user, $key, $branchId);

        if ($visibility === null) {
            return false;
        }

        if ($record === null) {
            return true;
        }

        return $this->recordWithinVisibility($user, $record, $visibility, $key);
    }

    public function grantedInstitutionIds(
        Authenticatable $user,
        string $key,
        bool $includeAssignedAndOwn = false,
    ): ?array {
        if (! $user instanceof User || $user->organization_id === null) {
            return [];
        }

        $permission = Permission::query()->where('key', $key)->first();

        if ($permission === null || $permission->is_deprecated) {
            return [];
        }

        $currentPortal = $this->tenantContext->portal ?? Portal::App->value;

        if ($permission->portal->value !== $currentPortal) {
            return [];
        }

        $organizationId = (int) $user->organization_id;
        $moduleKey = strtok($key, '.') ?: $key;

        if (! $this->entitlements->isEnabled($organizationId, $moduleKey)) {
            return [];
        }

        $compiled = $this->compiledMap($user);

        if (isset($compiled['denies']['*'][$key])) {
            return [];
        }

        $isEligible = static fn (string $visibility): bool => match (VisibilityLevel::from($visibility)) {
            VisibilityLevel::Organization,
            VisibilityLevel::Institution,
            VisibilityLevel::Branch => true,
            VisibilityLevel::Assigned,
            VisibilityLevel::Own => $includeAssignedAndOwn,
        };

        if (
            ! isset($compiled['denies'][self::ORG_BUCKET][$key])
            && isset($compiled['grants'][self::ORG_BUCKET][$key])
            && $isEligible($compiled['grants'][self::ORG_BUCKET][$key])
        ) {
            return null;
        }

        $institutionIds = [];
        $grantedBranchIds = [];

        foreach ($compiled['grants'] as $bucket => $bucketGrants) {
            $bucketKey = (string) $bucket;

            if (! isset($bucketGrants[$key]) || isset($compiled['denies'][$bucket][$key])) {
                continue;
            }

            if (! $isEligible($bucketGrants[$key])) {
                continue;
            }

            if ($bucketKey === self::ORG_BUCKET || $bucketKey === '*') {
                continue;
            }

            if (str_starts_with($bucketKey, self::INSTITUTION_BUCKET_PREFIX)) {
                $instId = (int) substr($bucketKey, strlen(self::INSTITUTION_BUCKET_PREFIX));
                if ($instId > 0) {
                    $institutionIds[] = $instId;
                }

                continue;
            }

            if (ctype_digit($bucketKey)) {
                $branchId = (int) $bucketKey;
                if ($branchId > 0) {
                    $grantedBranchIds[] = $branchId;
                }
            }
        }

        if ($grantedBranchIds !== []) {
            $branchInstitutionIds = Tenancy::bypass(
                static fn (): array => Branch::query()
                    ->where('organization_id', $organizationId)
                    ->whereIn('id', $grantedBranchIds)
                    ->pluck('institution_id')
                    ->map(static fn ($id): int => (int) $id)
                    ->all(),
                'Resolve institution ids from branch grants for DEC-340.',
            );
            $institutionIds = [...$institutionIds, ...$branchInstitutionIds];
        }

        $unique = array_values(array_unique(array_filter($institutionIds, static fn (int $id): bool => $id > 0)));
        sort($unique);

        return $unique;
    }

    public function visibility(
        Authenticatable $user,
        string $key,
        ?int $branchId = null,
    ): ?VisibilityLevel {
        if (! $user instanceof User) {
            return null;
        }

        $permission = Permission::query()->where('key', $key)->first();

        if ($permission === null || $permission->is_deprecated) {
            return null;
        }

        $currentPortal = $this->tenantContext->portal ?? Portal::App->value;

        if ($permission->portal->value !== $currentPortal) {
            return null;
        }

        if ($user->organization_id !== null) {
            $moduleKey = strtok($key, '.') ?: $key;

            if (! $this->entitlements->isEnabled((int) $user->organization_id, $moduleKey)) {
                return null;
            }
        }

        $compiled = $this->compiledMap($user);
        $bucket = $branchId === null ? self::ORG_BUCKET : (string) $branchId;

        if (isset($compiled['denies'][$bucket][$key]) || isset($compiled['denies']['*'][$key])) {
            return null;
        }

        $visibility = $compiled['grants'][$bucket][$key]
            ?? ($branchId !== null ? ($compiled['grants'][self::ORG_BUCKET][$key] ?? null) : null)
            ?? ($compiled['grants']['*'][$key] ?? null);

        if ($visibility === null) {
            return null;
        }

        return VisibilityLevel::from($visibility);
    }

    /**
     * @return array{grants: array<string, array<string, string>>, denies: array<string, array<string, bool>>}
     */
    private function compiledMap(User $user): array
    {
        if ($user->organization_id === null) {
            return $this->rememberPlatformMap($user);
        }

        $cacheKey = $this->permissionCache->compiledTenantCacheKey((int) $user->id);
        $ttl = $this->resolveTtl($user);

        /** @var array{grants: array<string, array<string, string>>, denies: array<string, array<string, bool>>} $map */
        $map = $this->tenantCache->remember($cacheKey, $ttl, fn (): array => $this->buildTenantMap($user));

        return $map;
    }

    /**
     * @return array{grants: array<string, array<string, string>>, denies: array<string, array<string, bool>>}
     */
    private function rememberPlatformMap(User $user): array
    {
        $cacheKey = $this->permissionCache->compiledPlatformCacheKey((int) $user->id);
        $ttl = min(3600, $this->resolveTtl($user));

        /** @var array{grants: array<string, array<string, string>>, denies: array<string, array<string, bool>>} $map */
        $map = $this->cache->remember($cacheKey, $ttl, fn (): array => $this->buildPlatformMap($user));

        return $map;
    }

    /**
     * @return array{grants: array<string, array<string, string>>, denies: array<string, array<string, bool>>}
     */
    private function buildTenantMap(User $user): array
    {
        $today = CarbonImmutable::today();
        $organizationId = (int) $user->organization_id;

        $assignments = UserRoleAssignment::query()
            ->where('organization_id', $organizationId)
            ->where('user_id', $user->id)
            ->with(['role.rolePermissions.permission'])
            ->get();

        $overrides = UserPermissionOverride::query()
            ->where('organization_id', $organizationId)
            ->where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->with('permission')
            ->get()
            ->filter(static fn (UserPermissionOverride $row): bool => $row->isActiveAt(CarbonImmutable::now()));

        $branchIds = Branch::query()
            ->where('organization_id', $organizationId)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $buckets = [self::ORG_BUCKET => true, '*' => true];
        foreach ($branchIds as $branchId) {
            $buckets[(string) $branchId] = true;
        }

        $grants = [];
        $denies = [];

        foreach ($overrides as $override) {
            $permission = $override->permission;
            if ($permission === null || $permission->is_deprecated) {
                continue;
            }

            $targetBuckets = $this->bucketsForScope($override->scope_type, $override->scope_id, $branchIds, $organizationId);

            foreach ($targetBuckets as $bucket) {
                if ($override->effect === PermissionOverrideEffect::Deny) {
                    $denies[$bucket][$permission->key] = true;

                    continue;
                }

                $visibility = $override->visibility ?? VisibilityLevel::Branch;
                $visibility = $visibility->capByScope($override->scope_type);
                $this->mergeGrant($grants, $bucket, $permission->key, $visibility, $override->scope_type, (bool) $permission->org_scope_only);
            }
        }

        foreach ($assignments as $assignment) {
            if (! $assignment->isActiveOn($today)) {
                continue;
            }

            $role = $assignment->role;
            if (! $role instanceof Role) {
                continue;
            }

            $targetBuckets = $this->bucketsForScope($assignment->scope_type, $assignment->scope_id, $branchIds, $organizationId);

            foreach ($role->rolePermissions as $rolePermission) {
                $permission = $rolePermission->permission;
                if ($permission === null || $permission->is_deprecated) {
                    continue;
                }

                if ($permission->org_scope_only && $assignment->scope_type !== ScopeType::Organization) {
                    continue;
                }

                $visibility = $rolePermission->visibility
                    ?? $assignment->visibility
                    ?? $role->default_visibility;
                $visibility = $visibility->capByScope($assignment->scope_type);

                foreach ($targetBuckets as $bucket) {
                    $this->mergeGrant($grants, $bucket, $permission->key, $visibility, $assignment->scope_type, (bool) $permission->org_scope_only);
                }
            }
        }

        return ['grants' => $grants, 'denies' => $denies];
    }

    /**
     * @return array{grants: array<string, array<string, string>>, denies: array<string, array<string, bool>>}
     */
    private function buildPlatformMap(User $user): array
    {
        $grants = [];
        $denies = [];

        $platformRoles = PlatformUserRole::query()
            ->where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->with(['role.rolePermissions.permission'])
            ->get();

        foreach ($platformRoles as $platformRole) {
            $role = $platformRole->role;
            if (! $role instanceof Role) {
                continue;
            }

            foreach ($role->rolePermissions as $rolePermission) {
                $permission = $rolePermission->permission;
                if ($permission === null || $permission->is_deprecated || $permission->portal !== Portal::Platform) {
                    continue;
                }

                $visibility = $rolePermission->visibility ?? $role->default_visibility;
                $this->mergeGrant($grants, '*', $permission->key, $visibility, ScopeType::Organization, false);
            }
        }

        return ['grants' => $grants, 'denies' => $denies];
    }

    /**
     * @param  array<string, array<string, string>>  $grants
     */
    private function mergeGrant(
        array &$grants,
        string $bucket,
        string $key,
        VisibilityLevel $visibility,
        ScopeType $scopeType,
        bool $orgScopeOnly,
    ): void {
        if ($orgScopeOnly && $scopeType !== ScopeType::Organization) {
            return;
        }

        $capped = $visibility->capByScope($scopeType);
        $existing = $grants[$bucket][$key] ?? null;

        if ($existing === null || VisibilityLevel::from($existing)->rank() < $capped->rank()) {
            $grants[$bucket][$key] = $capped->value;
        }
    }

    /**
     * @param  list<int>  $branchIds
     * @return list<string>
     */
    private function bucketsForScope(
        ScopeType $scopeType,
        ?int $scopeId,
        array $branchIds,
        int $organizationId,
    ): array {
        return match ($scopeType) {
            ScopeType::Organization => [self::ORG_BUCKET, ...array_map(static fn (int $id): string => (string) $id, $branchIds)],
            ScopeType::Institution => $scopeId !== null
                ? [self::INSTITUTION_BUCKET_PREFIX.$scopeId, ...$this->branchBucketsForInstitution($scopeId, $organizationId)]
                : [],
            ScopeType::Branch => $scopeId !== null ? [(string) $scopeId] : [],
        };
    }

    /**
     * @return list<string>
     */
    private function branchBucketsForInstitution(?int $institutionId, int $organizationId): array
    {
        if ($institutionId === null) {
            return [];
        }

        $ids = Branch::query()
            ->where('organization_id', $organizationId)
            ->where('institution_id', $institutionId)
            ->pluck('id')
            ->map(static fn ($id): string => (string) $id)
            ->all();

        return $ids;
    }

    private function resolveTtl(User $user): int
    {
        $now = CarbonImmutable::now();
        $nextExpiry = $now->addHour();

        if ($user->organization_id !== null) {
            $assignmentEnds = UserRoleAssignment::query()
                ->where('user_id', $user->id)
                ->where('organization_id', $user->organization_id)
                ->whereNotNull('ends_on')
                ->pluck('ends_on');

            foreach ($assignmentEnds as $endsOn) {
                if ($endsOn !== null) {
                    $end = CarbonImmutable::parse((string) $endsOn)->endOfDay();
                    if ($end->gt($now) && $end->lt($nextExpiry)) {
                        $nextExpiry = $end;
                    }
                }
            }

            $overrideEnds = UserPermissionOverride::query()
                ->where('user_id', $user->id)
                ->where('organization_id', $user->organization_id)
                ->whereNull('revoked_at')
                ->whereNotNull('expires_at')
                ->pluck('expires_at');

            foreach ($overrideEnds as $expiresAt) {
                if ($expiresAt !== null) {
                    $end = CarbonImmutable::parse((string) $expiresAt);
                    if ($end->gt($now) && $end->lt($nextExpiry)) {
                        $nextExpiry = $end;
                    }
                }
            }
        }

        $seconds = max(1, $nextExpiry->getTimestamp() - $now->getTimestamp());

        return min(3600, $seconds);
    }

    private function recordWithinVisibility(
        Authenticatable $user,
        object $record,
        VisibilityLevel $visibility,
        string $key = '',
    ): bool {
        if (! $user instanceof User) {
            return false;
        }

        if ($key !== '') {
            $institutionScope = new InstitutionScope($this, $this->assignedScopes);
            if ($institutionScope->isInstitutionOnlyRecord($record)) {
                if ($this->attributeInt($record, 'organization_id') !== (int) $user->organization_id) {
                    return false;
                }

                return $institutionScope->allowsRecord($user, $key, $record);
            }
        }

        return match ($visibility) {
            VisibilityLevel::Organization => $this->attributeInt($record, 'organization_id') === (int) $user->organization_id,
            VisibilityLevel::Institution => $this->recordInstitutionCovered($record),
            VisibilityLevel::Branch => $this->recordBranchCovered($record),
            VisibilityLevel::Assigned => $key !== '' && $this->assignedScopes->allowsBranchView($key) && $this->recordBranchCovered($record),
            VisibilityLevel::Own => $this->recordIsOwn((int) $user->id, $record),
        };
    }

    private function recordBranchCovered(object $record): bool
    {
        $branchId = $this->attributeInt($record, 'branch_id');

        return $branchId !== null && in_array($branchId, $this->tenantContext->allowedBranchIds, true);
    }

    private function recordInstitutionCovered(object $record): bool
    {
        $institutionId = $this->attributeInt($record, 'institution_id');

        if ($institutionId !== null) {
            return in_array($institutionId, $this->tenantContext->institutionIds, true);
        }

        return $this->recordBranchCovered($record);
    }

    private function recordIsOwn(int $userId, object $record): bool
    {
        foreach (['user_id', 'created_by', 'subject_user_id', 'owner_user_id'] as $attribute) {
            if ($this->attributeInt($record, $attribute) === $userId) {
                return true;
            }
        }

        return false;
    }

    private function attributeInt(object $record, string $attribute): ?int
    {
        if (! isset($record->{$attribute}) || ! is_numeric($record->{$attribute})) {
            return null;
        }

        return (int) $record->{$attribute};
    }

    public function bumpUserVersion(int $userId): int
    {
        return $this->permissionCache->bumpUserVersion($userId);
    }

    public function bumpOrgRoleVersion(): int
    {
        return $this->permissionCache->bumpOrgRoleVersion();
    }

    public function hasSensitivePermission(Authenticatable $user): bool
    {
        if (! $user instanceof User) {
            return false;
        }

        if ($user->isPlatformUser()) {
            return true;
        }

        $resolved = $this->resolveEffectiveKeys($user);

        if ($resolved === []) {
            return false;
        }

        return Permission::query()
            ->whereIn('key', $resolved)
            ->where('is_sensitive', true)
            ->exists();
    }

    /**
     * @return list<string>
     */
    private function resolveEffectiveKeys(User $user): array
    {
        $keys = [];

        foreach (Permission::query()->where('is_deprecated', false)->pluck('key') as $key) {
            if (! is_string($key)) {
                continue;
            }

            if ($this->visibility($user, $key) !== null) {
                $keys[] = $key;
            }
        }

        return $keys;
    }
}
