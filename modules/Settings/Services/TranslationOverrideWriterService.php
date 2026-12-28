<?php

declare(strict_types=1);

namespace Modules\Settings\Services;

use Modules\Core\Contracts\TranslationOverrideWriter;
use Modules\Settings\Actions\SaveTerminologyOverride;
use Modules\Settings\Models\TranslationOverride;

final class TranslationOverrideWriterService implements TranslationOverrideWriter
{
    public function __construct(
        private readonly SaveTerminologyOverride $saveTerminologyOverride,
    ) {}

    public function exists(string $locale, string $key): bool
    {
        return TranslationOverride::query()
            ->where('locale', $locale)
            ->where('translation_key', $key)
            ->exists();
    }

    public function set(string $locale, string $key, string $value, ?int $userId = null, ?string $reason = null): void
    {
        $this->saveTerminologyOverride->execute(
            locale: $locale,
            key: $key,
            value: $value,
            userId: $userId,
            reason: $reason,
        );
    }
}
