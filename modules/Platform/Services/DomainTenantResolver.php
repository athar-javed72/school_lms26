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

        /** @var array<string, mixed>|string $cached */
        $cached = $store->remember(
            $cacheKey,
            now()->addMinutes(self::CACHE_TTL_MINUTES),
            function () use ($normalizedHost): array|string {
                $tenant = $this->lookupByHost($normalizedHost);

                return $tenant instanceof ResolvedTenant
                    ? $this->toCachePayload($tenant)
                    : self::CACHE_MISS;
            },
        );

        if (! is_array($cached)) {
            return null;
        }

        $tenant = $this->fromCachePayload($cached);

        if ($tenant->redirectToDomain !== null) {
            if ($tenant->redirectUntil === null || now()->gt(Carbon::parse($tenant->redirectUntil))) {
                return null;
            }
        }

        return $tenant;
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

    /**
     * @return array{
     *     organizationId: int,
     *     organizationUuid: string,
     *     slug: string,
     *     status: string,
     *     timezone: string,
     *     locale: string,
     *     redirectToDomain: string|null,
     *     redirectUntil: string|null
     * }
     */
    private function toCachePayload(ResolvedTenant $tenant): array
    {
        return [
            'organizationId' => $tenant->organizationId,
            'organizationUuid' => $tenant->organizationUuid,
            'slug' => $tenant->slug,
            'status' => $tenant->status,
            'timezone' => $tenant->timezone,
            'locale' => $tenant->locale,
            'redirectToDomain' => $tenant->redirectToDomain,
            'redirectUntil' => $tenant->redirectUntil,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function fromCachePayload(array $payload): ResolvedTenant
    {
        return new ResolvedTenant(
            organizationId: (int) ($payload['organizationId'] ?? 0),
            organizationUuid: (string) ($payload['organizationUuid'] ?? ''),
            slug: (string) ($payload['slug'] ?? ''),
            status: (string) ($payload['status'] ?? ''),
            timezone: (string) ($payload['timezone'] ?? 'Asia/Karachi'),
            locale: (string) ($payload['locale'] ?? 'en'),
            redirectToDomain: isset($payload['redirectToDomain']) && is_string($payload['redirectToDomain'])
                ? $payload['redirectToDomain']
                : null,
            redirectUntil: isset($payload['redirectUntil']) && is_string($payload['redirectUntil'])
                ? $payload['redirectUntil']
                : null,
        );
    }

    private function store(): Repository
    {
        return $this->cache->store();
    }
}
