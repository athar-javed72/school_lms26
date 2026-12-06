<?php

declare(strict_types=1);

namespace Modules\Approval\Services;

final class ConditionEvaluator
{
    /**
     * @param  array<string, mixed>|null  $condition
     * @param  array<string, mixed>  $payload
     */
    public function passes(?array $condition, array $payload): bool
    {
        if ($condition === null || $condition === []) {
            return true;
        }

        $field = $condition['field'] ?? null;
        $op = $condition['op'] ?? null;

        if (! is_string($field) || $field === '' || ! is_string($op) || $op === '') {
            return false;
        }

        $actual = $payload[$field] ?? null;
        $expected = $condition['value'] ?? null;

        return match ($op) {
            '=' => $this->equals($actual, $expected),
            '!=' => ! $this->equals($actual, $expected),
            '>' => is_numeric($actual) && is_numeric($expected) && (float) $actual > (float) $expected,
            '>=' => is_numeric($actual) && is_numeric($expected) && (float) $actual >= (float) $expected,
            '<' => is_numeric($actual) && is_numeric($expected) && (float) $actual < (float) $expected,
            '<=' => is_numeric($actual) && is_numeric($expected) && (float) $actual <= (float) $expected,
            'in' => is_array($expected) && $this->inList($actual, $expected),
            'not_in' => is_array($expected) && ! $this->inList($actual, $expected),
            default => false,
        };
    }

    private function equals(mixed $actual, mixed $expected): bool
    {
        if (is_bool($expected)) {
            return filter_var($actual, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === $expected;
        }

        if (is_numeric($actual) && is_numeric($expected)) {
            return (float) $actual === (float) $expected;
        }

        return (string) $actual === (string) $expected;
    }

    /**
     * @param  list<mixed>  $expected
     */
    private function inList(mixed $actual, array $expected): bool
    {
        foreach ($expected as $item) {
            if ($this->equals($actual, $item)) {
                return true;
            }
        }

        return false;
    }
}
