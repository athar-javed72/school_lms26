<?php

declare(strict_types=1);

namespace Modules\Academic\Services;

use Modules\Core\Contracts\SettingValueValidator;
use Modules\Core\Exceptions\DomainRuleViolation;

/**
 * Validates academic.class_name_pattern: must contain {level} and only known placeholders.
 */
final class ClassNamePatternValidator implements SettingValueValidator
{
    private const KNOWN_PLACEHOLDERS = ['level', 'group'];

    public function validate(mixed $value): string
    {
        if (! is_string($value)) {
            throw new DomainRuleViolation(
                errorCode: 'academic.invalid_class_name_pattern',
                translationKey: 'academic::errors.invalid_class_name_pattern',
            );
        }

        $pattern = trim($value);
        if ($pattern === '' || mb_strlen($pattern) > 80 || ! str_contains($pattern, '{level}')) {
            throw new DomainRuleViolation(
                errorCode: 'academic.invalid_class_name_pattern',
                translationKey: 'academic::errors.invalid_class_name_pattern',
            );
        }

        preg_match_all('/\{([^}]*)\}/', $pattern, $matches);
        foreach ($matches[1] as $placeholder) {
            if (! in_array($placeholder, self::KNOWN_PLACEHOLDERS, true)) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.invalid_class_name_pattern_placeholder',
                    translationKey: 'academic::errors.invalid_class_name_pattern_placeholder',
                    context: ['placeholder' => '{'.$placeholder.'}'],
                );
            }
        }

        // Reject stray unbalanced braces.
        $withoutKnown = str_replace(['{level}', '{group}'], '', $pattern);
        if (str_contains($withoutKnown, '{') || str_contains($withoutKnown, '}')) {
            throw new DomainRuleViolation(
                errorCode: 'academic.invalid_class_name_pattern',
                translationKey: 'academic::errors.invalid_class_name_pattern',
            );
        }

        return $pattern;
    }
}
