<?php

declare(strict_types=1);

namespace Modules\Core\Money;

use InvalidArgumentException;

final readonly class Currency
{
    public function __construct(
        public string $code,
        public int $minorUnits = 2,
        public string $symbol = '',
    ) {
        if (preg_match('/^[A-Z]{3}$/', $this->code) !== 1) {
            throw new InvalidArgumentException("Invalid ISO-4217 currency code [{$this->code}].");
        }

        if ($this->minorUnits < 0 || $this->minorUnits > 4) {
            throw new InvalidArgumentException("Unsupported minor units [{$this->minorUnits}] for currency [{$this->code}].");
        }
    }

    public static function pkr(): self
    {
        return new self('PKR', 2, 'Rs');
    }

    public static function fromCode(string $code): self
    {
        $normalized = strtoupper(trim($code));

        return match ($normalized) {
            'PKR' => self::pkr(),
            'USD' => new self('USD', 2, '$'),
            'GBP' => new self('GBP', 2, '£'),
            'EUR' => new self('EUR', 2, '€'),
            'SAR' => new self('SAR', 2, 'SAR'),
            'AED' => new self('AED', 2, 'AED'),
            default => new self($normalized, 2, $normalized),
        };
    }

    public function displaySymbol(): string
    {
        return $this->symbol !== '' ? $this->symbol : $this->code;
    }

    public function equals(self $other): bool
    {
        return $this->code === $other->code && $this->minorUnits === $other->minorUnits;
    }

    public function __toString(): string
    {
        return $this->code;
    }
}
