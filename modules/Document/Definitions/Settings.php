<?php

declare(strict_types=1);

namespace Modules\Document\Definitions;

final class Settings
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            [
                'key' => 'document.default_locale_mode',
                'type' => 'enum',
                'default' => 'bilingual',
                'scopes' => ['organization', 'institution'],
                'tighten_only' => false,
                'category' => 'document',
                'label_key' => 'document::settings.default_locale_mode',
                'help_key' => 'document::settings.default_locale_mode_help',
                'rules' => ['string', 'in:en,ur,bilingual'],
                'options' => ['en', 'ur', 'bilingual'],
                'tighten_direction' => 'max',
            ],
        ];
    }
}
