<?php

declare(strict_types=1);

namespace Modules\Platform\Services;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Modules\Core\Contracts\EntitlementChecker;
use Modules\Platform\Enums\SubscriptionStatus;
use Modules\Platform\Models\OrganizationModule;
use Modules\Platform\Models\OrganizationSubscription;
use Modules\Platform\Models\PlanModule;

final class EntitlementService implements EntitlementChecker
{
    public function isEnabled(int $organizationId, string $moduleKey): bool
    {
        return in_array($moduleKey, $this->enabledModules($organizationId), true);
    }

    public function enabledModules(int $organizationId): array
    {
        $version = $this->version($organizationId);

        /** @var list<string> $modules */
        $modules = $this->store()->remember(
            $this->cacheKey($organizationId, $version),
            now()->addHour(),
            fn (): array => $this->resolve($organizationId),
        );

        return $modules;
    }

    public function forget(int $organizationId): void
    {
        $store = $this->store();
        $versionKey = $this->versionKey($organizationId);
        $current = (int) $store->get($versionKey, 1);
        $store->forever($versionKey, $current + 1);
    }

    /**
     * @return list<string>
     */
    public function dependencyWarnings(string $moduleKey, bool $enabling): array
    {
        /** @var array<string, array{depends_on?: list<string>}> $manifest */
        $manifest = config('modules', []);
        $warnings = [];

        if ($enabling) {
            foreach ($manifest[$moduleKey]['depends_on'] ?? [] as $dependency) {
                $warnings[] = $dependency;
            }

            return $warnings;
        }

        foreach ($manifest as $key => $meta) {
            $dependencies = $meta['depends_on'] ?? [];
            if (in_array($moduleKey, $dependencies, true)) {
                $warnings[] = $key;
            }
        }

        return $warnings;
    }

    /**
     * @return list<string>
     */
    private function resolve(int $organizationId): array
    {
        /** @var array<string, array{tier?: string, depends_on?: list<string>}> $manifest */
        $manifest = config('modules', []);
        $today = CarbonImmutable::today();

        /** @var array<string, true> $enabled */
        $enabled = [];

        foreach ($manifest as $key => $meta) {
            if (($meta['tier'] ?? null) === 'core') {
                $enabled[$key] = true;
            }
        }

        $subscription = OrganizationSubscription::query()
            ->where('organization_id', $organizationId)
            ->whereIn('status', [SubscriptionStatus::Trial->value, SubscriptionStatus::Active->value])
            ->whereDate('starts_on', '<=', $today->toDateString())
            ->where(static function ($query) use ($today): void {
                $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today->toDateString());
            })
            ->orderByDesc('starts_on')
            ->orderByDesc('id')
            ->first();

        if ($subscription instanceof OrganizationSubscription) {
            $planModules = PlanModule::query()
                ->where('plan_id', $subscription->plan_id)
                ->pluck('module_key');

            foreach ($planModules as $moduleKey) {
                if (is_string($moduleKey) && isset($manifest[$moduleKey])) {
                    $enabled[$moduleKey] = true;
                }
            }
        }

        $overrides = OrganizationModule::query()
            ->where('organization_id', $organizationId)
            ->get();

        foreach ($overrides as $override) {
            if (! isset($manifest[$override->module_key])) {
                continue;
            }

            if (! $this->overrideIsCurrent($override, $today)) {
                continue;
            }

            if (($manifest[$override->module_key]['tier'] ?? null) === 'core') {
                continue;
            }

            if ($override->is_enabled) {
                $enabled[$override->module_key] = true;
            } else {
                unset($enabled[$override->module_key]);
            }
        }

        $changed = true;
        while ($changed) {
            $changed = false;
            foreach (array_keys($enabled) as $key) {
                if (($manifest[$key]['tier'] ?? null) === 'core') {
                    continue;
                }

                foreach ($manifest[$key]['depends_on'] ?? [] as $dependency) {
                    if (! isset($enabled[$dependency])) {
                        unset($enabled[$key]);
                        $changed = true;
                        break;
                    }
                }
            }
        }

        $keys = array_keys($enabled);
        sort($keys);

        return $keys;
    }

    private function overrideIsCurrent(OrganizationModule $override, CarbonImmutable $today): bool
    {
        if ($override->starts_on !== null && $override->starts_on->startOfDay()->gt($today)) {
            return false;
        }

        return $override->ends_on === null || $override->ends_on->startOfDay()->gte($today);
    }

    private function version(int $organizationId): int
    {
        return (int) $this->store()->get($this->versionKey($organizationId), 1);
    }

    private function cacheKey(int $organizationId, int $version): string
    {
        return "org:{$organizationId}:entitlements:v{$version}";
    }

    private function versionKey(int $organizationId): string
    {
        return "org:{$organizationId}:entitlements:version";
    }

    private function store(): Repository
    {
        return Cache::store();
    }
}
