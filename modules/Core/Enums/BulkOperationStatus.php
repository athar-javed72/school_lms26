<?php

declare(strict_types=1);

namespace Modules\Core\Enums;

enum BulkOperationStatus: string
{
    case Pending = 'pending';
    case Running = 'running';
    case Completed = 'completed';
    case CompletedWithErrors = 'completed_with_errors';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return __("core::enums.bulk_operation_status.{$this->value}");
    }
}
