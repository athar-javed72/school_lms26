<?php

declare(strict_types=1);

return [
    'request_status' => [
        'pending' => 'زیر التوا',
        'returned' => 'واپس بھیجی گئی',
        'approved' => 'منظور',
        'rejected' => 'مسترد',
        'withdrawn' => 'واپس لی گئی',
        'apply_failed' => 'اطلاق ناکام',
        'expired' => 'میعاد ختم',
    ],
    'step_status' => [
        'pending' => 'زیر التوا',
        'approved' => 'منظور',
        'rejected' => 'مسترد',
        'returned' => 'واپس',
        'skipped' => 'چھوڑی گئی',
        'escalated' => 'اعلیٰ سطح پر بھیجی گئی',
    ],
    'assignee_status' => [
        'pending' => 'زیر التوا',
        'acted' => 'عمل کیا',
        'superseded' => 'منسوخ',
    ],
    'action_type' => [
        'submitted' => 'جمع کرائی گئی',
        'resubmitted' => 'دوبارہ جمع',
        'approved' => 'منظور',
        'rejected' => 'مسترد',
        'returned' => 'واپس',
        'withdrawn' => 'واپس لی گئی',
        'escalated' => 'اعلیٰ سطح',
        'commented' => 'تبصرہ',
        'applied' => 'لاگو',
        'apply_failed' => 'اطلاق ناکام',
    ],
    'step_mode' => [
        'any' => 'کوئی ایک',
        'all' => 'سب کی منظوری',
    ],
];
