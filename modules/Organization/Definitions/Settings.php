<?php

declare(strict_types=1);

namespace Modules\Organization\Definitions;

final class Settings
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            [
                'key' => 'organization.show_urdu_names',
                'type' => 'bool',
                'default' => true,
                'scopes' => ['organization'],
                'tighten_only' => false,
                'category' => 'general',
                'label_key' => 'organization::settings.show_urdu_names',
                'help_key' => 'organization::settings.show_urdu_names_help',
                'rules' => ['boolean'],
            ],
        ];
    }
}
