<?php

declare(strict_types=1);

namespace Modules\Academic\Definitions;

use Modules\Academic\Services\SessionDefaultsResolver;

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
            ],
        ];
    }
}
