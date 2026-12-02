<?php

declare(strict_types=1);

namespace Modules\Core\Support\Registries;

use Modules\Core\Data\NumberingFormat;
use Modules\Core\Exceptions\DomainRuleViolation;

final class NumberingFormatRegistry
{
    /**
     * @var array<string, NumberingFormat>
     */
    private array $formats = [];

    public function register(string $sequenceKey, NumberingFormat $format): void
    {
        $this->formats[$sequenceKey] = $format;
    }

    public function has(string $sequenceKey): bool
    {
        return isset($this->formats[$sequenceKey]);
    }

    public function get(string $sequenceKey): NumberingFormat
    {
        if (! isset($this->formats[$sequenceKey])) {
            throw new DomainRuleViolation(
                errorCode: 'core.numbering_sequence_not_registered',
                translationKey: 'core::errors.numbering_sequence_not_registered',
                context: ['key' => $sequenceKey],
            );
        }

        return $this->formats[$sequenceKey];
    }

    /**
     * @return array<string, NumberingFormat>
     */
    public function all(): array
    {
        return $this->formats;
    }
}
