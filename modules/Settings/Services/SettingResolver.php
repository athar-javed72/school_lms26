<?php

declare(strict_types=1);

namespace Modules\Settings\Services;

use Illuminate\Support\Facades\Cache;
use Modules\Core\Support\TenantCache;
use Modules\Core\Tenancy\TenantContext;
use Modules\Organization\Models\Branch;
use Modules\Settings\Data\ResolvedSetting;
use Modules\Settings\Enums\SettingScope;
use Modules\Settings\Models\PlatformSetting;
use Modules\Settings\Models\Setting;
use Modules\Settings\Support\SettingRegistry;

final class SettingResolver
{
    public function __construct(
        private readonly SettingRegistry $registry,
        private readonly TenantContext $context,
        private readonly TenantCache $cache,
    ) {}

    public function get(string $key, mixed $default = null): mixed
    {
        if (! $this->registry->has($key)) {
            return $default;
        }

        return $this->resolve($key, $this->activeBranchId(), $this->activeInstitutionId())->value;
    }

    public function resolve(string $key, ?int $branchId = null, ?int $institutionId = null): ResolvedSetting
    {
        $definition = $this->registry->get($key);
        $stored = $this->storedMap();
        $platform = $this->platformMap();

        $branchValue = $branchId !== null
            ? ($stored[SettingScope::Branch->value][$branchId][$key] ?? null)
            : null;
        if (is_array($branchValue)) {
            return new ResolvedSetting($key, $branchValue['value'], SettingScope::Branch->value, true);
        }

        $institutionValue = $institutionId !== null
            ? ($stored[SettingScope::Institution->value][$institutionId][$key] ?? null)
            : null;
        if (is_array($institutionValue)) {
            return new ResolvedSetting($key, $institutionValue['value'], SettingScope::Institution->value, true);
        }

        $organizationId = $this->context->requireOrganization();
        $organizationValue = $stored[SettingScope::Organization->value][$organizationId][$key] ?? null;
        if (is_array($organizationValue)) {
            return new ResolvedSetting($key, $organizationValue['value'], SettingScope::Organization->value, $branchId !== null || $institutionId !== null);
        }

        if (array_key_exists($key, $platform)) {
            return new ResolvedSetting($key, $platform[$key], 'platform', true);
        }

        return new ResolvedSetting($key, $definition->default, 'default', false);
    }

    public function resolveAt(string $key, SettingScope $scope, int $scopeId): ResolvedSetting
    {
        $branchId = $scope === SettingScope::Branch ? $scopeId : null;
        $institutionId = $scope === SettingScope::Institution ? $scopeId : null;

        if ($scope === SettingScope::Branch) {
            $branch = Branch::query()->find($scopeId);
            $institutionId = $branch !== null ? (int) $branch->institution_id : null;
        }

        if ($scope === SettingScope::Organization) {
            $branchId = null;
            $institutionId = null;
        }

        $resolved = $this->resolve($key, $branchId, $institutionId);
        $own = $this->ownValue($key, $scope, $scopeId);

        return new ResolvedSetting(
            key: $key,
            value: $resolved->value,
            source: $own !== null ? $scope->value : $resolved->source,
            overridden: $own !== null,
        );
    }

    public function parentValue(string $key, SettingScope $scope, int $scopeId): mixed
    {
        if ($scope === SettingScope::Branch) {
            $branch = Branch::query()->find($scopeId);
            $institutionId = $branch !== null ? (int) $branch->institution_id : null;

            return $this->resolveAboveBranch($key, $institutionId)->value;
        }

        if ($scope === SettingScope::Institution) {
            return $this->resolve($key, null, null)->value;
        }

        $platform = $this->platformMap();
        if (array_key_exists($key, $platform)) {
            return $platform[$key];
        }

        return $this->registry->get($key)->default;
    }

    public function bumpVersion(): int
    {
        $organizationId = $this->context->requireOrganization();
        $key = "org:{$organizationId}:settings:version";
        $next = ((int) Cache::get($key, 1)) + 1;
        Cache::forever($key, $next);

        return $next;
    }

    public function version(): int
    {
        $organizationId = $this->context->requireOrganization();

        return (int) Cache::get("org:{$organizationId}:settings:version", 1);
    }

    public function bumpPlatformVersion(): int
    {
        $next = ((int) Cache::get('platform:settings:version', 1)) + 1;
        Cache::forever('platform:settings:version', $next);

        return $next;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function ownValue(string $key, SettingScope $scope, int $scopeId): ?array
    {
        $row = $this->storedMap()[$scope->value][$scopeId][$key] ?? null;

        return is_array($row) ? $row : null;
    }

    private function resolveAboveBranch(string $key, ?int $institutionId): ResolvedSetting
    {
        $stored = $this->storedMap();
        $platform = $this->platformMap();

        if ($institutionId !== null) {
            $institutionValue = $stored[SettingScope::Institution->value][$institutionId][$key] ?? null;
            if (is_array($institutionValue)) {
                return new ResolvedSetting($key, $institutionValue['value'], SettingScope::Institution->value, true);
            }
        }

        $organizationId = $this->context->requireOrganization();
        $organizationValue = $stored[SettingScope::Organization->value][$organizationId][$key] ?? null;
        if (is_array($organizationValue)) {
            return new ResolvedSetting($key, $organizationValue['value'], SettingScope::Organization->value, true);
        }

        if (array_key_exists($key, $platform)) {
            return new ResolvedSetting($key, $platform[$key], 'platform', true);
        }

        return new ResolvedSetting($key, $this->registry->get($key)->default, 'default', false);
    }

    /**
     * @return array<string, array<int, array<string, array{present: true, value: mixed}>>>
     */
    private function storedMap(): array
    {
        $organizationId = $this->context->requireOrganization();
        $version = $this->version();
        $platformVersion = (int) Cache::get('platform:settings:version', 1);
        $cacheKey = "settings:rows:v{$version}:p{$platformVersion}";

        /** @var array<string, array<int, array<string, array{present: true, value: mixed}>>> $map */
        $map = $this->cache->rememberForever($cacheKey, function () use ($organizationId): array {
            $built = [
                SettingScope::Organization->value => [],
                SettingScope::Institution->value => [],
                SettingScope::Branch->value => [],
            ];

            $rows = Setting::query()->where('organization_id', $organizationId)->get();
            foreach ($rows as $row) {
                $scope = $row->scope_type->value;
                $built[$scope][(int) $row->scope_id][$row->setting_key] = [
                    'present' => true,
                    'value' => $row->value,
                ];
            }

            return $built;
        });

        return $map;
    }

    /**
     * @return array<string, mixed>
     */
    private function platformMap(): array
    {
        $version = (int) Cache::get('platform:settings:version', 1);

        /** @var array<string, mixed> $map */
        $map = Cache::rememberForever("platform:settings:rows:v{$version}", static function (): array {
            $built = [];
            foreach (PlatformSetting::query()->get() as $row) {
                $built[$row->setting_key] = $row->value;
            }

            return $built;
        });

        return $map;
    }

    private function activeBranchId(): ?int
    {
        $branchId = $this->context->activeBranchId;

        return is_numeric($branchId) ? (int) $branchId : null;
    }

    private function activeInstitutionId(): ?int
    {
        $branchId = $this->activeBranchId();
        if ($branchId === null) {
            return null;
        }

        $branch = Branch::query()->find($branchId);

        return $branch !== null ? (int) $branch->institution_id : null;
    }
}
