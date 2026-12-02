<?php

declare(strict_types=1);

namespace Modules\Platform\Services;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Modules\Core\Contracts\Tenancy\ResolvedTenant;
use Modules\Core\Contracts\Tenancy\TenantResolver;
use Modules\Organization\Enums\OrganizationStatus;
use Modules\Organization\Models\Organization;
use Modules\Platform\Enums\DomainType;
use Modules\Platform\Models\OrganizationDomain;

final class DomainTenantResolver implements TenantResolver
{
    private const CACHE_MISS = '__DARSORA_TENANT_MISS__';

    private const CACHE_TTL_MINUTES = 15;

    public function __construct(
        private readonly CacheFactory $cache,
    ) {}

    public function resolveByHost(string $host): ?ResolvedTenant
    {
        $normalizedHost = Str::lower(trim($host));
        if ($normalizedHost === '') {
            return null;
        }

        $store = $this->store();
        $version = (int) $store->get($this->versionKey($normalizedHost), 1);
        $cacheKey = $this->hostCacheKey($normalizedHost, $version);

        $cached = $store->remember(
            $cacheKey,
            now()->addMinutes(self::CACHE_TTL_MINUTES),
            fn (): ResolvedTenant|string => $this->lookupByHost($normalizedHost) ?? self::CACHE_MISS,
        );

        if (! $cached instanceof ResolvedTenant) {
            return null;
        }

        if ($cached->redirectToDomain !== null) {
            if ($cached->redirectUntil === null || now()->gt(Carbon::parse($cached->redirectUntil))) {
                return null;
            }
        }

        return $cached;
    }

    public function invalidateHost(string $host): void
    {
        $normalizedHost = Str::lower(trim($host));
        if ($normalizedHost === '') {
            return;
        }

        $store = $this->store();
        $versionKey = $this->versionKey($normalizedHost);
        $currentVersion = (int) $store->get($versionKey, 1);

        $store->forget($this->hostCacheKey($normalizedHost, $currentVersion));
        $store->forever($versionKey, $currentVersion + 1);
    }

    public function invalidateForOrganization(int $organizationId): void
    {
        if ($organizationId <= 0) {
            return;
        }

        /** @var list<string> $domains */
        $domains = OrganizationDomain::query()
            ->where('organization_id', $organizationId)
            ->pluck('domain')
            ->all();

        foreach ($domains as $domain) {
            $this->invalidateHost($domain);
        }
    }

    public function hostCacheKey(string $host, int $version): string
    {
        return "host:{$host}:v{$version}";
    }

    public function currentCacheKey(string $host): string
    {
        $normalizedHost = Str::lower(trim($host));
        $version = (int) $this->store()->get($this->versionKey($normalizedHost), 1);

        return $this->hostCacheKey($normalizedHost, $version);
    }

    private function lookupByHost(string $normalizedHost): ?ResolvedTenant
    {
        $domain = OrganizationDomain::query()
            ->where('domain', $normalizedHost)
            ->first();

        if (! $domain instanceof OrganizationDomain) {
            return null;
        }

        if ($domain->type === DomainType::Custom && $domain->verified_at === null) {
            return null;
        }

        $organization = Organization::query()->find($domain->organization_id);
        if (! $organization instanceof Organization) {
            return null;
        }

        if ($organization->status === OrganizationStatus::Archived) {
            return null;
        }

        if ($domain->redirect_until !== null) {
            if (now()->gt($domain->redirect_until)) {
                return null;
            }

            $primary = OrganizationDomain::query()
                ->where('organization_id', $organization->id)
                ->where('is_primary', true)
                ->where('domain', '!=', $domain->domain)
                ->where(static function ($query): void {
                    $query->where('type', DomainType::PlatformSubdomain->value)
                        ->orWhereNotNull('verified_at');
                })
                ->first();

            if (! $primary instanceof OrganizationDomain) {
                return null;
            }

            return new ResolvedTenant(
                organizationId: (int) $organization->id,
                organizationUuid: (string) $organization->uuid,
                slug: (string) $organization->slug,
                status: $organization->status->value,
                timezone: (string) $organization->timezone,
                locale: (string) $organization->default_locale,
                redirectToDomain: (string) $primary->domain,
                redirectUntil: $domain->redirect_until->toIso8601String(),
            );
        }

        return new ResolvedTenant(
            organizationId: (int) $organization->id,
            organizationUuid: (string) $organization->uuid,
            slug: (string) $organization->slug,
            status: $organization->status->value,
            timezone: (string) $organization->timezone,
            locale: (string) $organization->default_locale,
        );
    }

    private function versionKey(string $normalizedHost): string
    {
        return "host_version:{$normalizedHost}";
    }

    private function store(): Repository
    {
        return $this->cache->store();
    }
}
