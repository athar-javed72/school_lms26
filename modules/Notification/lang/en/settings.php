<?php

declare(strict_types=1);

return [
    'quiet_hours_start' => 'Quiet hours start',
    'quiet_hours_start_help' => 'From this time (organization time, 24-hour HH:MM) SMS messages wait until quiet hours end. Urgent messages such as sign-in codes are still sent.',
    'quiet_hours_end' => 'Quiet hours end',
    'quiet_hours_end_help' => 'Held SMS messages are sent after this time (organization time, 24-hour HH:MM).',
    'dedupe_minutes' => 'Duplicate window (minutes)',
    'dedupe_minutes_help' => 'The same message to the same person about the same record is sent only once within this many minutes. Set 0 to turn it off.',
    'sms_credit_warning_percent' => 'SMS credit warning (%)',
    'sms_credit_warning_percent_help' => 'Organization owners are warned when this share of the monthly SMS credits is used, and again at 100%.',
];
