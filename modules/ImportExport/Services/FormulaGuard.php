<?php

declare(strict_types=1);

namespace Modules\ImportExport\Services;

/**
 * Neutralizes spreadsheet formula injection (D12 12.7) on every exported string cell.
 */
final class FormulaGuard
{
    public static function escape(mixed $value): mixed
    {
        if ($value === null || is_bool($value) || is_int($value) || is_float($value)) {
            return $value;
        }

        $text = is_string($value) ? $value : (string) json_encode($value, JSON_UNESCAPED_UNICODE);

        if ($text === '') {
            return '';
        }

        if (preg_match('/^[\x00-\x20]*[=+\-@]/', $text) === 1
            || str_starts_with($text, "\t")
            || str_starts_with($text, "\r")) {
            return "'".$text;
        }

        return $text;
    }

    /**
     * @param  array<int|string, mixed>  $row
     * @return list<mixed>
     */
    public static function escapeRow(array $row): array
    {
        $escaped = [];
        foreach ($row as $value) {
            $escaped[] = self::escape($value);
        }

        return $escaped;
    }
}
