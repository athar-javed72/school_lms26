<?php

declare(strict_types=1);

namespace Modules\Academic\Services;

use Modules\Core\Exceptions\DomainRuleViolation;

/**
 * Validates and normalizes subject/mapping default_components JSON arrays.
 */
final class SubjectComponentsValidator
{
    /**
     * @return list<array{code: string, name: string, max: int}>
     */
    public function validate(mixed $components): array
    {
        if (! is_array($components) || $components === []) {
            throw new DomainRuleViolation(
                errorCode: 'academic.invalid_components',
                translationKey: 'academic::errors.invalid_components',
            );
        }

        $seenCodes = [];
        $normalized = [];

        foreach ($components as $item) {
            if (! is_array($item)) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.invalid_components',
                    translationKey: 'academic::errors.invalid_components',
                );
            }

            $code = strtoupper(trim((string) ($item['code'] ?? '')));
            $name = trim((string) ($item['name'] ?? ''));
            $maxRaw = $item['max'] ?? null;

            if ($code === '' || strlen($code) > 20 || $name === '' || strlen($name) > 60) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.invalid_components',
                    translationKey: 'academic::errors.invalid_components',
                );
            }

            if (isset($seenCodes[$code])) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.duplicate_component_code',
                    translationKey: 'academic::errors.duplicate_component_code',
                    context: ['code' => $code],
                );
            }

            if (! is_numeric($maxRaw) || (float) $maxRaw <= 0 || floor((float) $maxRaw) !== (float) $maxRaw) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.invalid_component_max',
                    translationKey: 'academic::errors.invalid_component_max',
                    context: ['code' => $code],
                );
            }

            $seenCodes[$code] = true;
            $normalized[] = [
                'code' => $code,
                'name' => $name,
                'max' => (int) $maxRaw,
            ];
        }

        return $normalized;
    }

    /**
     * Parse either a JSON string or compact "TH:75,PR:25" text into normalized component items.
     *
     * @return list<array{code: string, name: string, max: int}>
     */
    public function parseInput(string $raw): array
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            throw new DomainRuleViolation(
                errorCode: 'academic.invalid_components',
                translationKey: 'academic::errors.invalid_components',
            );
        }

        if (str_starts_with($trimmed, '[')) {
            $decoded = json_decode($trimmed, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.invalid_components',
                    translationKey: 'academic::errors.invalid_components',
                );
            }

            return $this->validate($decoded);
        }

        $items = [];
        foreach (explode(',', $trimmed) as $part) {
            $pair = array_map('trim', explode(':', trim($part)));
            if (count($pair) < 2 || $pair[0] === '' || $pair[1] === '') {
                throw new DomainRuleViolation(
                    errorCode: 'academic.invalid_components',
                    translationKey: 'academic::errors.invalid_components',
                );
            }

            $code = strtoupper($pair[0]);
            $max = $pair[1];
            $name = isset($pair[2]) && $pair[2] !== '' ? $pair[2] : $this->defaultComponentName($code);

            $items[] = [
                'code' => $code,
                'name' => $name,
                'max' => is_numeric($max) ? (float) $max : $max,
            ];
        }

        return $this->validate($items);
    }

    /**
     * @param  list<array{code: string, name: string, max: int}>  $components
     */
    public function formatCompact(array $components): string
    {
        $parts = [];
        foreach ($components as $component) {
            $parts[] = $component['code'].' '.$component['max'];
        }

        return implode(', ', $parts);
    }

    private function defaultComponentName(string $code): string
    {
        return match ($code) {
            'TH' => 'Theory',
            'PR' => 'Practical',
            'AS' => 'AS Papers',
            'A2' => 'A2 Papers',
            'P1' => 'Paper 1',
            'P2' => 'Paper 2',
            'P3' => 'Paper 3',
            'P4' => 'Paper 4',
            default => $code,
        };
    }
}
