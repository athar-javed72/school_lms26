<?php

declare(strict_types=1);

use Modules\Core\Enums\FilePurpose;

return [
    'disk' => env('FILESYSTEM_DISK', 'private'),

    'temp_disk' => 'tmp',

    'temp_ttl_hours' => (int) env('UPLOADS_TEMP_TTL_HOURS', 24),

    'signed_url_ttl_minutes' => (int) env('UPLOADS_SIGNED_URL_TTL_MINUTES', 5),

    'max_bytes' => [
        FilePurpose::Photo->value => (int) env('UPLOAD_MAX_PHOTO_BYTES', 5 * 1024 * 1024),
        FilePurpose::Document->value => (int) env('UPLOAD_MAX_DOCUMENT_BYTES', 10 * 1024 * 1024),
        FilePurpose::Attachment->value => (int) env('UPLOAD_MAX_ATTACHMENT_BYTES', 10 * 1024 * 1024),
        FilePurpose::Import->value => (int) env('UPLOAD_MAX_IMPORT_BYTES', 20 * 1024 * 1024),
        FilePurpose::Export->value => (int) env('UPLOAD_MAX_EXPORT_BYTES', 50 * 1024 * 1024),
        FilePurpose::GeneratedPdf->value => (int) env('UPLOAD_MAX_PDF_BYTES', 25 * 1024 * 1024),
    ],

    'image_max_dimensions' => [
        FilePurpose::Photo->value => ['width' => 1600, 'height' => 1600],
        FilePurpose::Document->value => ['width' => 2400, 'height' => 2400],
        FilePurpose::Attachment->value => ['width' => 2400, 'height' => 2400],
    ],
];
