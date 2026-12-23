<?php

declare(strict_types=1);

namespace Modules\Notification\Services;

use BackedEnum;
use DateTimeInterface;
use Stringable;

/**
 * Replaces {{placeholder}} tokens. Unknown placeholders render as empty strings so a
 * customized template never leaks raw braces to recipients.
 */
final class TemplateRenderer
{
    /**
     * @param  array<string, mixed>  $values
     */
    public function render(string $template, array $values): string
    {
        $rendered = preg_replace_callback(
            '/\{\{\s*([a-zA-Z_][a-zA-Z0-9_\.]*)\s*\}\}/u',
            fn (array $match): string => $this->stringify($values[$match[1]] ?? null),
            $template,
        );

        return trim((string) $rendered);
    }

    /**
     * @return list<string>
     */
    public function placeholdersIn(string $template): array
    {
        preg_match_all('/\{\{\s*([a-zA-Z_][a-zA-Z0-9_\.]*)\s*\}\}/u', $template, $matches);

        return array_values(array_unique($matches[1]));
    }

    private function stringify(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? '1' : '0',
            is_scalar($value) => (string) $value,
            $value instanceof BackedEnum => (string) $value->value,
            $value instanceof DateTimeInterface => $value->format('Y-m-d H:i'),
            $value instanceof Stringable => (string) $value,
            default => '',
        };
    }
}
