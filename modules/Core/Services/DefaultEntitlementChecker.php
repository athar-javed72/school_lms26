<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use Modules\Core\Contracts\EntitlementChecker;

/**
 * Temporary entitlement checker until Platform binds its implementation in P01.5.
 * Core-tier modules are always entitled; all others are not.
 */
final class DefaultEntitlementChecker implements EntitlementChecker
{
    public function isEnabled(int $organizationId, string $moduleKey): bool
    {
        unset($organizationId);

        $tier = config("modules.{$moduleKey}.tier");

        return is_string($tier) && $tier === 'core';
    }

    public function enabledModules(int $organizationId): array
    {
        unset($organizationId);

        $enabled = [];

        /** @var array<string, array{tier?: mixed}> $modules */
        $modules = config('modules', []);

        foreach ($modules as $key => $meta) {
            if (($meta['tier'] ?? null) === 'core') {
                $enabled[] = $key;
            }
        }

        return $enabled;
    }
}
