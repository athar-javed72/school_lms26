<?php

declare(strict_types=1);

return [
    'import_job_status' => [
        'uploaded' => 'Uploaded',
        'mapping' => 'Mapping',
        'validating' => 'Validating',
        'validated' => 'Validated',
        'importing' => 'Importing',
        'completed' => 'Completed',
        'completed_with_errors' => 'Completed with errors',
        'failed' => 'Failed',
        'cancelled' => 'Cancelled',
        'undone' => 'Undone',
    ],
    'import_job_row_status' => [
        'valid' => 'Valid',
        'warning' => 'Warning',
        'error' => 'Error',
        'imported' => 'Imported',
        'skipped' => 'Skipped',
    ],
    'export_job_status' => [
        'queued' => 'Queued',
        'processing' => 'Processing',
        'completed' => 'Ready',
        'failed' => 'Failed',
        'expired' => 'Expired',
    ],
    'export_format' => [
        'xlsx' => 'Excel (XLSX)',
        'csv' => 'CSV',
        'pdf' => 'PDF',
    ],
    'record_type' => [
        'user' => 'User',
    ],
];
