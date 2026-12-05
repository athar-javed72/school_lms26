<?php

declare(strict_types=1);

namespace Modules\Identity\Definitions;

final class Settings
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            [
                'key' => 'identity.require_two_factor_for_sensitive',
                'type' => 'bool',
                'default' => true,
                'scopes' => ['organization', 'institution', 'branch'],
                'tighten_only' => true,
                'tighten_direction' => 'bool_on',
                'category' => 'security',
                'label_key' => 'identity::settings.require_two_factor',
                'help_key' => 'identity::settings.require_two_factor_help',
                'rules' => ['boolean'],
            ],
        ];
    }
}
