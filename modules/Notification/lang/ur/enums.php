<?php

declare(strict_types=1);

return [
    'channel' => [
        'sms' => 'ایس ایم ایس',
        'email' => 'ای میل',
        'whatsapp' => 'واٹس ایپ',
        'in_app' => 'ایپ کے اندر',
        'push' => 'پُش',
    ],
    'dispatch_status' => [
        'queued' => 'قطار میں',
        'held_quiet_hours' => 'روکا گیا (خاموش اوقات)',
        'sent' => 'بھیج دیا گیا',
        'delivered' => 'موصول ہو گیا',
        'failed' => 'ناکام',
        'cancelled' => 'منسوخ',
        'skipped_quota' => 'چھوڑ دیا گیا (کریڈٹ کی حد)',
        'skipped_preference' => 'چھوڑ دیا گیا (ترجیح)',
        'skipped_duplicate' => 'چھوڑ دیا گیا (دہرا پیغام)',
    ],
    'delivery_attempt_status' => [
        'pending' => 'زیر التوا',
        'succeeded' => 'کامیاب',
        'failed' => 'ناکام',
    ],
];
