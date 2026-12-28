<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\HtmlString;
use Modules\Core\Money\Money;

final class Formatting
{
    public static function money(
        Money|string|int $amount,
        ?string $currency = null,
        bool $southAsianGrouping = false,
        bool $accountingNegative = false,
    ): string {
        if ($amount instanceof Money) {
            $money = $amount;
        } elseif (is_int($amount)) {
            $money = Money::of($amount, $currency);
        } else {
            $money = Money::fromDecimalString($amount, $currency);
        }

        return $money->format($southAsianGrouping, $accountingNegative);
    }

    public static function number(
        int|float|string $value,
        int $decimals = 0,
        bool $southAsianGrouping = false,
    ): string {
        $raw = trim((string) $value);

        if ($raw === '') {
            return '';
        }

        $negative = str_starts_with($raw, '-');
        $unsigned = ltrim($raw, '+-');

        if ($decimals > 0) {
            $formatted = number_format((float) $unsigned, $decimals, '.', '');
            [$whole, $frac] = explode('.', $formatted, 2);
        } elseif (str_contains($unsigned, '.')) {
            [$whole, $frac] = explode('.', $unsigned, 2);
            $frac = rtrim($frac, '0');
        } else {
            $whole = $unsigned;
            $frac = '';
        }

        $whole = ltrim($whole, '0');
        $whole = $whole === '' ? '0' : $whole;

        $grouped = $southAsianGrouping
            ? self::formatSouthAsianGrouping($whole)
            : self::formatInternationalGrouping($whole);

        $prefix = $negative && ($whole !== '0' || $frac !== '') ? '-' : '';

        return $frac !== '' ? "{$prefix}{$grouped}.{$frac}" : "{$prefix}{$grouped}";
    }

    public static function renderNumber(
        int|float|string $value,
        int $decimals = 0,
        bool $southAsianGrouping = false,
    ): HtmlString {
        $formatted = self::number($value, $decimals, $southAsianGrouping);

        return new HtmlString('<bdi dir="ltr" class="font-numeric tabular-nums">'.e($formatted).'</bdi>');
    }

    public static function date(
        CarbonInterface|string|null $value,
        string $format = 'date',
        ?string $timezone = null,
        ?string $locale = null,
    ): string {
        if ($value === null || $value === '') {
            return __('ui.not_set');
        }

        $resolvedTimezone = $timezone ?? 'Asia/Karachi';
        $resolvedLocale = $locale ?? app()->getLocale();

        $date = $value instanceof CarbonInterface
            ? CarbonImmutable::instance($value)
            : CarbonImmutable::parse($value, 'UTC');

        $localized = $date->setTimezone($resolvedTimezone)->locale($resolvedLocale);

        return match ($format) {
            'compact' => $localized->format('d/m/Y'),
            'time' => $localized->translatedFormat('g:i A'),
            'datetime' => $resolvedLocale === 'ur'
                ? $localized->translatedFormat('j F Y, g:i A')
                : $localized->translatedFormat('j M Y, g:i A'),
            default => $resolvedLocale === 'ur'
                ? $localized->translatedFormat('j F Y')
                : $localized->translatedFormat('j M Y'),
        };
    }

    public static function dateDirection(string $format = 'date', ?string $locale = null): string
    {
        $resolvedLocale = $locale ?? app()->getLocale();

        return $resolvedLocale === 'ur' && $format !== 'compact' ? 'rtl' : 'ltr';
    }

    public static function renderDate(
        CarbonInterface|string|null $value,
        string $format = 'date',
        ?string $timezone = null,
        ?string $locale = null,
    ): HtmlString {
        $formatted = self::date($value, $format, $timezone, $locale);

        if ($value === null || $value === '') {
            return new HtmlString(e($formatted));
        }

        $dir = self::dateDirection($format, $locale);

        return new HtmlString(
            '<bdi dir="'.$dir.'" class="font-numeric tabular-nums whitespace-nowrap">'.e($formatted).'</bdi>'
        );
    }

    private static function formatInternationalGrouping(string $digits): string
    {
        return (string) preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $digits);
    }

    private static function formatSouthAsianGrouping(string $digits): string
    {
        if (strlen($digits) <= 3) {
            return $digits;
        }

        $lastThree = substr($digits, -3);
        $rest = substr($digits, 0, -3);
        $groupedRest = (string) preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);

        return $groupedRest.','.$lastThree;
    }
}
