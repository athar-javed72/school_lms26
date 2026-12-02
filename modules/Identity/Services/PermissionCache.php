<?php

declare(strict_types=1);

namespace Modules\Identity\Services;

use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Modules\Core\Support\TenantCache;
use Modules\Core\Tenancy\TenantContext;

final class PermissionCache
{
    private const USER_VERSION_PREFIX = 'perm:user-version:';

    private const ORG_ROLE_VERSION_KEY = 'perm:org-role-version';

    public function __construct(
        private readonly TenantCache $tenantCache,
        private readonly CacheRepository $cache,
        private readonly TenantContext $tenantContext,
    ) {}

    public function userVersion(int $userId): int
    {
        if ($this->tenantContext->hasOrganization()) {
            $value = $this->tenantCache->get(self::USER_VERSION_PREFIX.$userId, 0);

            return is_int($value) ? $value : (int) $value;
        }

        $value = $this->cache->get('platform:'.self::USER_VERSION_PREFIX.$userId, 0);

        return is_int($value) ? $value : (int) $value;
    }

    public function orgRoleVersion(): int
    {
        if (! $this->tenantContext->hasOrganization()) {
            return 0;
        }

        $value = $this->tenantCache->get(self::ORG_ROLE_VERSION_KEY, 0);

        return is_int($value) ? $value : (int) $value;
    }

    public function bumpUserVersion(int $userId): int
    {
        if ($this->tenantContext->hasOrganization()) {
            $result = $this->tenantCache->increment(self::USER_VERSION_PREFIX.$userId);

            return is_int($result) ? $result : $this->userVersion($userId);
        }

        $result = $this->cache->increment('platform:'.self::USER_VERSION_PREFIX.$userId);

        return is_int($result) ? $result : $this->userVersion($userId);
    }

    public function bumpOrgRoleVersion(): int
    {
        if (! $this->tenantContext->hasOrganization()) {
            return 0;
        }

        $result = $this->tenantCache->increment(self::ORG_ROLE_VERSION_KEY);

        return is_int($result) ? $result : $this->orgRoleVersion();
    }

    public function compiledTenantCacheKey(int $userId): string
    {
        $userVersion = $this->userVersion($userId);
        $orgVersion = $this->orgRoleVersion();

        return "perm:user:{$userId}:v{$userVersion}.{$orgVersion}";
    }

    public function compiledPlatformCacheKey(int $userId): string
    {
        $userVersion = $this->userVersion($userId);

        return "platform:perm:user:{$userId}:v{$userVersion}";
    }
}
