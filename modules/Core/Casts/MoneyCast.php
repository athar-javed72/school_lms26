<?php

declare(strict_types=1);

namespace Modules\Core\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Modules\Core\Money\Currency;
use Modules\Core\Money\Money;

/**
 * @implements CastsAttributes<Money, mixed>
 */
final class MoneyCast implements CastsAttributes
{
    public function __construct(
        private readonly string $currencyAttribute = 'currency',
        private readonly string $defaultCurrency = 'PKR',
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?Money
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof Money) {
            return $value;
        }

        if (is_float($value)) {
            throw new InvalidArgumentException("Float values are not permitted for money attribute [{$key}].");
        }

        $currencyCode = $attributes[$this->currencyAttribute] ?? $this->defaultCurrency;
        $currency = is_string($currencyCode) && $currencyCode !== ''
            ? Currency::fromCode($currencyCode)
            : Currency::fromCode($this->defaultCurrency);

        return Money::fromDecimalString((string) $value, $currency);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_float($value)) {
            throw new InvalidArgumentException("Float values are not permitted for money attribute [{$key}].");
        }

        if ($value instanceof Money) {
            return $value->toDecimalString();
        }

        if (! is_string($value)) {
            throw new InvalidArgumentException("Money attribute [{$key}] requires a Money instance or decimal string.");
        }

        $currencyCode = $attributes[$this->currencyAttribute] ?? $this->defaultCurrency;
        $currency = is_string($currencyCode) && $currencyCode !== ''
            ? Currency::fromCode($currencyCode)
            : Currency::fromCode($this->defaultCurrency);

        return Money::fromDecimalString($value, $currency)->toDecimalString();
    }
}
