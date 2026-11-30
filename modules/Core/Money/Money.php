<?php

declare(strict_types=1);

namespace Modules\Core\Money;

use InvalidArgumentException;

final readonly class Money
{
    public Currency $currency;

    public function __construct(
        public int $amount,
        ?Currency $currency = null,
    ) {
        $this->currency = $currency ?? Currency::pkr();
    }

    public static function of(int $minorUnits, Currency|string|null $currency = null): self
    {
        return new self($minorUnits, self::resolveCurrency($currency));
    }

    public static function zero(Currency|string|null $currency = null): self
    {
        return new self(0, self::resolveCurrency($currency));
    }

    public static function fromDecimalString(string $value, Currency|string|null $currency = null): self
    {
        $resolvedCurrency = self::resolveCurrency($currency);
        $trimmed = trim($value);

        if (preg_match('/^([+-])?(?:(\d+)(?:\.(\d*))?|\.(\d+))$/', $trimmed, $matches) !== 1) {
            throw new InvalidArgumentException("Invalid decimal money string [{$value}].");
        }

        $sign = $matches[1] === '-' ? -1 : 1;
        $wholePart = $matches[2] !== '' ? $matches[2] : '0';
        $fracPart = ($matches[3] ?? '') !== '' ? $matches[3] : ($matches[4] ?? '');

        $minorUnits = $resolvedCurrency->minorUnits;

        if ($minorUnits === 0) {
            $roundedWhole = self::roundHalfUpDigits($wholePart, $fracPart);

            return new self($sign * (int) $roundedWhole, $resolvedCurrency);
        }

        if (strlen($fracPart) <= $minorUnits) {
            $paddedFrac = str_pad($fracPart, $minorUnits, '0', STR_PAD_RIGHT);
            $combined = ltrim($wholePart.$paddedFrac, '0');
            $minor = $combined === '' ? 0 : (int) $combined;

            return new self($minor === 0 ? 0 : $sign * $minor, $resolvedCurrency);
        }

        $keptFrac = substr($fracPart, 0, $minorUnits);
        $overflowFrac = substr($fracPart, $minorUnits);
        $baseDigits = $wholePart.$keptFrac;
        $roundedDigits = self::roundHalfUpDigits($baseDigits, $overflowFrac);
        $minor = (int) $roundedDigits;

        return new self($minor === 0 ? 0 : $sign * $minor, $resolvedCurrency);
    }

    public function toDecimalString(): string
    {
        $minorUnits = $this->currency->minorUnits;
        $negative = $this->amount < 0;
        $abs = abs($this->amount);

        if ($minorUnits === 0) {
            return ($negative ? '-' : '').$abs;
        }

        $factor = 10 ** $minorUnits;
        $major = intdiv($abs, $factor);
        $minor = $abs % $factor;

        return ($negative ? '-' : '').$major.'.'.str_pad((string) $minor, $minorUnits, '0', STR_PAD_LEFT);
    }

    public function add(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->amount + $other->amount, $this->currency);
    }

    public function subtract(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->amount - $other->amount, $this->currency);
    }

    public function multiply(int|string $multiplier): self
    {
        if (is_int($multiplier)) {
            return new self($this->amount * $multiplier, $this->currency);
        }

        $trimmed = trim($multiplier);

        if (preg_match('/^([+-])?(?:(\d+)(?:\.(\d*))?|\.(\d+))$/', $trimmed, $matches) !== 1) {
            throw new InvalidArgumentException("Invalid multiplier [{$multiplier}].");
        }

        $multiplierSign = $matches[1] === '-' ? -1 : 1;
        $amountSign = $this->amount < 0 ? -1 : 1;
        $resultSign = $multiplierSign * $amountSign;

        $whole = $matches[2] !== '' ? $matches[2] : '0';
        $frac = ($matches[3] ?? '') !== '' ? $matches[3] : ($matches[4] ?? '');
        $scale = strlen($frac);

        $leftDigits = (string) abs($this->amount);
        $rightDigits = ltrim($whole.$frac, '0');

        if ($leftDigits === '0' || $rightDigits === '') {
            return new self(0, $this->currency);
        }

        $product = self::multiplyDigitStrings($leftDigits, $rightDigits);

        if ($scale === 0) {
            return new self($resultSign * (int) $product, $this->currency);
        }

        $padded = str_pad($product, $scale + 1, '0', STR_PAD_LEFT);
        $quotientDigits = substr($padded, 0, -$scale);
        $remainderDigits = substr($padded, -$scale);

        $rounded = self::roundHalfUpDigits($quotientDigits, $remainderDigits);
        $finalMagnitude = (int) $rounded;

        return new self($finalMagnitude === 0 ? 0 : $resultSign * $finalMagnitude, $this->currency);
    }

    /**
     * Allocate this money amount across ratios without losing minor units.
     * Any remainder is distributed 1 minor unit at a time to the earliest parts.
     *
     * @param  list<int>  $ratios
     * @return non-empty-list<self>
     */
    public function allocate(array $ratios): array
    {
        if ($ratios === []) {
            throw new InvalidArgumentException('Allocation ratios must not be empty.');
        }

        $totalRatio = 0;
        foreach ($ratios as $ratio) {
            if ($ratio < 0) {
                throw new InvalidArgumentException('Allocation ratios must be non-negative.');
            }
            $totalRatio += $ratio;
        }

        if ($totalRatio <= 0) {
            throw new InvalidArgumentException('Sum of allocation ratios must be positive.');
        }

        $sign = $this->amount < 0 ? -1 : 1;
        $absTotal = abs($this->amount);

        $shares = [];
        $allocated = 0;

        foreach ($ratios as $ratio) {
            $share = intdiv($absTotal * $ratio, $totalRatio);
            $shares[] = $share;
            $allocated += $share;
        }

        $remainder = $absTotal - $allocated;
        $index = 0;

        while ($remainder > 0) {
            if ($ratios[$index] > 0) {
                $shares[$index]++;
                $remainder--;
            }
            $index++;
        }

        $results = [];
        foreach ($shares as $share) {
            $value = $share === 0 ? 0 : $sign * $share;
            $results[] = new self($value, $this->currency);
        }

        return $results;
    }

    /**
     * @return non-empty-list<self>
     */
    public function allocateEqual(int $parts): array
    {
        if ($parts < 1) {
            throw new InvalidArgumentException('Equal allocation requires at least 1 part.');
        }

        return $this->allocate(array_fill(0, $parts, 1));
    }

    public function compare(self $other): int
    {
        $this->assertSameCurrency($other);

        return $this->amount <=> $other->amount;
    }

    public function equals(self $other): bool
    {
        return $this->currency->equals($other->currency) && $this->amount === $other->amount;
    }

    public function greaterThan(self $other): bool
    {
        return $this->compare($other) > 0;
    }

    public function greaterThanOrEqual(self $other): bool
    {
        return $this->compare($other) >= 0;
    }

    public function lessThan(self $other): bool
    {
        return $this->compare($other) < 0;
    }

    public function lessThanOrEqual(self $other): bool
    {
        return $this->compare($other) <= 0;
    }

    public function isZero(): bool
    {
        return $this->amount === 0;
    }

    public function isPositive(): bool
    {
        return $this->amount > 0;
    }

    public function isNegative(): bool
    {
        return $this->amount < 0;
    }

    public function abs(): self
    {
        return new self(abs($this->amount), $this->currency);
    }

    public function negate(): self
    {
        return new self($this->amount === 0 ? 0 : -$this->amount, $this->currency);
    }

    /**
     * Format according to D09 9.21 (e.g., "Rs 8,500", "Rs 8,500.50", "-Rs 500").
     */
    public function format(bool $southAsianGrouping = false, bool $accountingNegative = false): string
    {
        $minorUnits = $this->currency->minorUnits;
        $abs = abs($this->amount);
        $factor = $minorUnits > 0 ? (10 ** $minorUnits) : 1;

        $major = intdiv($abs, $factor);
        $minor = $abs % $factor;

        $groupedMajor = $southAsianGrouping
            ? self::formatSouthAsianGrouping((string) $major)
            : self::formatInternationalGrouping((string) $major);

        $number = $minor === 0
            ? $groupedMajor
            : $groupedMajor.'.'.str_pad((string) $minor, $minorUnits, '0', STR_PAD_LEFT);

        $formatted = $this->currency->displaySymbol().' '.$number;

        if ($this->amount < 0) {
            return $accountingNegative ? "({$formatted})" : "-{$formatted}";
        }

        return $formatted;
    }

    private function assertSameCurrency(self $other): void
    {
        if (! $this->currency->equals($other->currency)) {
            throw CurrencyMismatchException::between($this->currency, $other->currency);
        }
    }

    private static function resolveCurrency(Currency|string|null $currency): Currency
    {
        if ($currency === null) {
            return Currency::pkr();
        }

        if ($currency instanceof Currency) {
            return $currency;
        }

        return Currency::fromCode($currency);
    }

    private static function multiplyDigitStrings(string $a, string $b): string
    {
        $lenA = strlen($a);
        $lenB = strlen($b);
        $result = array_fill(0, $lenA + $lenB, 0);

        for ($i = $lenA - 1; $i >= 0; $i--) {
            $digitA = (int) $a[$i];
            for ($j = $lenB - 1; $j >= 0; $j--) {
                $sum = $digitA * (int) $b[$j] + $result[$i + $j + 1];
                $result[$i + $j + 1] = $sum % 10;
                $result[$i + $j] += intdiv($sum, 10);
            }
        }

        $str = ltrim(implode('', $result), '0');

        return $str === '' ? '0' : $str;
    }

    private static function roundHalfUpDigits(string $integerDigits, string $fractionalDigits): string
    {
        $trimmed = ltrim($integerDigits, '0');
        $base = $trimmed === '' ? '0' : $trimmed;

        if ($fractionalDigits === '' || $fractionalDigits[0] < '5') {
            return $base;
        }

        return self::incrementDigitString($base);
    }

    private static function incrementDigitString(string $digits): string
    {
        $chars = str_split($digits);
        $carry = 1;

        for ($i = count($chars) - 1; $i >= 0 && $carry > 0; $i--) {
            $sum = (int) $chars[$i] + $carry;
            $chars[$i] = (string) ($sum % 10);
            $carry = intdiv($sum, 10);
        }

        if ($carry > 0) {
            array_unshift($chars, (string) $carry);
        }

        return implode('', $chars);
    }

    private static function formatInternationalGrouping(string $digits): string
    {
        return (string) preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $digits);
    }

    private static function formatSouthAsianGrouping(string $digits): string
    {
        $len = strlen($digits);
        if ($len <= 3) {
            return $digits;
        }

        $lastThree = substr($digits, -3);
        $rest = substr($digits, 0, -3);
        $groupedRest = (string) preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);

        return $groupedRest.','.$lastThree;
    }
}
