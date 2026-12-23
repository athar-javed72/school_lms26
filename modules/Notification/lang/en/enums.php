<?php

declare(strict_types=1);

return [
    'channel' => [
        'sms' => 'SMS',
        'email' => 'Email',
        'whatsapp' => 'WhatsApp',
        'in_app' => 'In-app',
        'push' => 'Push',
    ],
    'dispatch_status' => [
        'queued' => 'Queued',
        'held_quiet_hours' => 'Held (quiet hours)',
        'sent' => 'Sent',
        'delivered' => 'Delivered',
        'failed' => 'Failed',
        'cancelled' => 'Cancelled',
        'skipped_quota' => 'Skipped (credit limit)',
        'skipped_preference' => 'Skipped (preference)',
        'skipped_duplicate' => 'Skipped (duplicate)',
    ],
    'delivery_attempt_status' => [
        'pending' => 'Pending',
        'succeeded' => 'Succeeded',
        'failed' => 'Failed',
    ],
];
