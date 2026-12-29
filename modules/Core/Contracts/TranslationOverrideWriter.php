<?php

declare(strict_types=1);

namespace Modules\Core\Contracts;

/**
 * Cross-module writer for tenant-scoped terminology overrides (MB-03/MB-06).
 * Bound by SettingsServiceProvider.
 */
interface TranslationOverrideWriter
{
    public function exists(string $locale, string $key): bool;

    public function set(string $locale, string $key, string $value, ?int $userId = null, ?string $reason = null): void;
}
