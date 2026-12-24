<?php

declare(strict_types=1);

namespace Modules\ImportExport\Definitions;

use Modules\ImportExport\Events\ExportReady;
use Modules\ImportExport\Events\ImportCompleted;

/**
 * ImportExport notification events (DEC-244).
 */
final class NotificationEvents
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            [
                'key' => 'import_export.import_completed',
                'event_class' => ImportCompleted::class,
                'placeholders' => [
                    'import_type' => 'users',
                    'status' => 'completed',
                    'imported_rows' => '50',
                    'error_rows' => '0',
                    'url' => '/app/import-export/import-jobs/01JF0000000000000000000000',
                ],
                'recipients' => ['user'],
                'channels' => ['in_app'],
                'templates' => [
                    'in_app' => [
                        'en' => [
                            'title' => 'Import finished',
                            'body' => 'Your {{ import_type }} import finished ({{ status }}): {{ imported_rows }} imported, {{ error_rows }} errors.',
                        ],
                        'ur' => [
                            'title' => 'درآمد مکمل',
                            'body' => 'آپ کی {{ import_type }} درآمد مکمل ہوئی ({{ status }}): {{ imported_rows }} درآمد، {{ error_rows }} غلطیاں۔',
                        ],
                    ],
                ],
            ],
            [
                'key' => 'import_export.export_ready',
                'event_class' => ExportReady::class,
                'placeholders' => [
                    'export_type' => 'audit_log',
                    'row_count' => '120',
                    'format' => 'XLSX',
                    'expires_at' => '2026-12-25T10:00:00+00:00',
                    'url' => '/app/import-export/export-jobs',
                ],
                'recipients' => ['user'],
                'channels' => ['in_app'],
                'templates' => [
                    'in_app' => [
                        'en' => [
                            'title' => 'Export ready to download',
                            'body' => 'Your {{ export_type }} {{ format }} export ({{ row_count }} rows) is ready and expires in 24 hours.',
                        ],
                        'ur' => [
                            'title' => 'برآمد ڈاؤن لوڈ کے لیے تیار',
                            'body' => 'آپ کی {{ export_type }} ({{ format }}) برآمد ({{ row_count }} قطاریں) تیار ہے اور 24 گھنٹے بعد ختم ہو جائے گی۔',
                        ],
                    ],
                ],
            ],
        ];
    }
}
