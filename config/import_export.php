<?php

declare(strict_types=1);

return [
    'chunk_size' => (int) env('IMPORT_EXPORT_CHUNK_SIZE', 200),
    'preview_limit' => 50,
    'max_rows' => (int) env('IMPORT_EXPORT_MAX_ROWS', 20000),
    'max_xlsx_uncompressed_bytes' => (int) env('IMPORT_MAX_UNCOMPRESSED_BYTES', 50 * 1024 * 1024),
    'export_expiry_hours' => 24,
    'import_rows_retention_days' => 90,
    'export_sync_threshold' => 0,
    'date_formats' => [
        'Y-m-d',
        'd-m-Y',
        'd/m/Y',
        'm/d/Y',
        'd M Y',
    ],
];
