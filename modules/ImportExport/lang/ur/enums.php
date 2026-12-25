<?php

declare(strict_types=1);

return [
    'import_job_status' => [
        'uploaded' => 'اپ لوڈ شدہ',
        'mapping' => 'میپنگ',
        'validating' => 'تصدیق جاری',
        'validated' => 'تصدیق شدہ',
        'importing' => 'درآمد جاری',
        'completed' => 'مکمل',
        'completed_with_errors' => 'غلطیوں کے ساتھ مکمل',
        'failed' => 'ناکام',
        'cancelled' => 'منسوخ',
        'undone' => 'واپس کیا گیا',
    ],
    'import_job_row_status' => [
        'valid' => 'درست',
        'warning' => 'انتباہ',
        'error' => 'غلطی',
        'imported' => 'درآمد شدہ',
        'skipped' => 'چھوڑ دیا گیا',
    ],
    'export_job_status' => [
        'queued' => 'قطار میں',
        'processing' => 'تیاری جاری',
        'completed' => 'تیار',
        'failed' => 'ناکام',
        'expired' => 'میعاد ختم',
    ],
    'export_format' => [
        'xlsx' => 'ایکسل (XLSX)',
        'csv' => 'CSV',
        'pdf' => 'PDF',
    ],
    'record_type' => [
        'user' => 'صارف',
    ],
];
