<?php

declare(strict_types=1);

namespace Modules\Approval\Definitions;

final class Settings
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            [
                'key' => 'approval.reminder_hours',
                'type' => 'int',
                'default' => 24,
                'scopes' => ['organization'],
                'tighten_only' => false,
                'category' => 'approval',
                'label_key' => 'approval::settings.reminder_hours',
                'help_key' => 'approval::settings.reminder_hours_help',
                'rules' => ['integer', 'min:1', 'max:168'],
                'options' => [],
                'tighten_direction' => 'max',
            ],
        ];
    }
}
