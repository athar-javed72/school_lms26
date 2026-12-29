<?php

declare(strict_types=1);

namespace Modules\Academic\Definitions;

use Modules\Academic\Services\ClassNameGenerator;
use Modules\Academic\Services\ClassNamePatternValidator;
use Modules\Academic\Services\SessionDefaultsResolver;
use Modules\Academic\Services\SessionDefaultsValidator;

final class Settings
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            [
                'key' => 'academic.session_defaults',
                'type' => 'json',
                'default' => SessionDefaultsResolver::defaultMatrix(),
                'scopes' => ['organization', 'institution'],
                'tighten_only' => false,
                'category' => 'academic',
                'label_key' => 'academic::settings.session_defaults',
                'help_key' => 'academic::settings.session_defaults_help',
                'rules' => ['array'],
                'form_view' => 'academic::app.settings.session-defaults',
                'validator' => SessionDefaultsValidator::class,
            ],
            [
                'key' => 'academic.section_capacity_mode',
                'type' => 'enum',
                'default' => 'warning',
                'scopes' => ['organization', 'institution', 'branch'],
                'tighten_only' => false,
                'category' => 'academic',
                'label_key' => 'academic::settings.section_capacity_mode',
                'help_key' => 'academic::settings.section_capacity_mode_help',
                'rules' => ['in:warning,hard'],
                'options' => ['warning', 'hard'],
            ],
            [
                'key' => 'academic.class_name_pattern',
                'type' => 'string',
                'default' => ClassNameGenerator::DEFAULT_PATTERN,
                'scopes' => ['organization', 'institution'],
                'tighten_only' => false,
                'category' => 'academic',
                'label_key' => 'academic::settings.class_name_pattern',
                'help_key' => 'academic::settings.class_name_pattern_help',
                'rules' => ['string', 'max:80'],
                'validator' => ClassNamePatternValidator::class,
            ],
        ];
    }
}
