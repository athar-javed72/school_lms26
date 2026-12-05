<?php

declare(strict_types=1);

namespace Modules\Settings\Services;

use Illuminate\Contracts\Translation\Loader;
use Illuminate\Support\Facades\Cache;
use Modules\Core\Tenancy\TenantContext;
use Modules\Settings\Models\TranslationOverride;

final class OverrideTranslationLoader implements Loader
{
    public function __construct(
        private readonly Loader $inner,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function load($locale, $group, $namespace = null): array
    {
        $lines = $this->inner->load($locale, $group, $namespace);

        $overrides = $this->overridesFor((string) $locale, (string) $group, is_string($namespace) ? $namespace : null);
        if ($overrides === []) {
            return $lines;
        }

        return array_replace_recursive($lines, $overrides);
    }

    public function addNamespace($namespace, $hint): void
    {
        $this->inner->addNamespace($namespace, $hint);
    }

    public function addJsonPath($path): void
    {
        $this->inner->addJsonPath($path);
    }

    /**
     * @return array<string, string>
     */
    public function namespaces(): array
    {
        return $this->inner->namespaces();
    }

    /**
     * @return array<string, mixed>
     */
    private function overridesFor(string $locale, string $group, ?string $namespace): array
    {
        $context = app(TenantContext::class);
        if (! $context->hasOrganization()) {
            return [];
        }

        $organizationId = $context->requireOrganization();
        $version = (int) Cache::get("org:{$organizationId}:i18n:version", 1);
        $cacheKey = "org:{$organizationId}:i18n:{$locale}:v{$version}";

        /** @var array<string, string> $flat */
        $flat = Cache::rememberForever($cacheKey, static function () use ($locale): array {
            $map = [];
            foreach (TranslationOverride::query()->where('locale', $locale)->get() as $row) {
                $map[$row->translation_key] = $row->value;
            }

            return $map;
        });

        $prefix = ($namespace !== null && $namespace !== '*')
            ? $namespace.'::'.$group.'.'
            : $group.'.';

        $nested = [];
        foreach ($flat as $key => $value) {
            if (! str_starts_with($key, $prefix)) {
                continue;
            }

            data_set($nested, substr($key, strlen($prefix)), $value);
        }

        return $nested;
    }
}
