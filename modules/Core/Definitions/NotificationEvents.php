<?php

declare(strict_types=1);

namespace Modules\Core\Definitions;

use Modules\Core\Events\BulkOperationCompleted;

/**
 * Core notification events (DEC-244).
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
                'key' => 'core.bulk_operation_completed',
                'event_class' => BulkOperationCompleted::class,
                'placeholders' => ['operation_type' => 'student_import', 'status' => 'completed', 'url' => '/bulk-operations/01JF0000000000000000000000'],
                'recipients' => ['user'],
                'channels' => ['in_app'],
                'templates' => [
                    'in_app' => [
                        'en' => ['title' => 'Bulk operation finished', 'body' => 'Your {{ operation_type }} bulk operation finished with status: {{ status }}.'],
                        'ur' => ['title' => 'بلک کارروائی مکمل', 'body' => 'آپ کی {{ operation_type }} بلک کارروائی اس حیثیت کے ساتھ مکمل ہوئی: {{ status }}۔'],
                    ],
                ],
            ],
        ];
    }
}
