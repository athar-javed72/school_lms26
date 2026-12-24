<?php

declare(strict_types=1);

namespace Modules\Notification\Definitions;

final class Settings
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function definitions(): array
    {
        $time = ['string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'];

        return [
            [
                'key' => 'notification.quiet_hours_start',
                'type' => 'string',
                'default' => '21:00',
                'scopes' => ['organization'],
                'tighten_only' => false,
                'category' => 'notification',
                'label_key' => 'notification::settings.quiet_hours_start',
                'help_key' => 'notification::settings.quiet_hours_start_help',
                'rules' => $time,
                'options' => [],
                'tighten_direction' => 'max',
            ],
            [
                'key' => 'notification.quiet_hours_end',
                'type' => 'string',
                'default' => '07:00',
                'scopes' => ['organization'],
                'tighten_only' => false,
                'category' => 'notification',
                'label_key' => 'notification::settings.quiet_hours_end',
                'help_key' => 'notification::settings.quiet_hours_end_help',
                'rules' => $time,
                'options' => [],
                'tighten_direction' => 'max',
            ],
            [
                'key' => 'notification.dedupe_minutes',
                'type' => 'int',
                'default' => 10,
                'scopes' => ['organization'],
                'tighten_only' => false,
                'category' => 'notification',
                'label_key' => 'notification::settings.dedupe_minutes',
                'help_key' => 'notification::settings.dedupe_minutes_help',
                'rules' => ['integer', 'min:0', 'max:1440'],
                'options' => [],
                'tighten_direction' => 'max',
            ],
            [
                'key' => 'notification.sms_credit_warning_percent',
                'type' => 'int',
                'default' => 80,
                'scopes' => ['organization'],
                'tighten_only' => false,
                'category' => 'notification',
                'label_key' => 'notification::settings.sms_credit_warning_percent',
                'help_key' => 'notification::settings.sms_credit_warning_percent_help',
                'rules' => ['integer', 'min:1', 'max:99'],
                'options' => [],
                'tighten_direction' => 'max',
            ],
        ];
    }
}
