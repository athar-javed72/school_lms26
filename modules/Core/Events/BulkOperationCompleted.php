<?php

declare(strict_types=1);

namespace Modules\Core\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Route;
use Modules\Core\Enums\BulkOperationStatus;

final class BulkOperationCompleted implements ShouldDispatchAfterCommit
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly int $organizationId,
        public readonly int $bulkOperationId,
        public readonly string $bulkOperationUuid,
        public readonly string $operationType,
        public readonly BulkOperationStatus $status,
        public readonly int $userId,
        public readonly ?int $resultFileId = null,
    ) {}

    /**
     * Placeholder values for core.bulk_operation_completed.
     *
     * @return array<string, string|null>
     */
    public function notificationPayload(): array
    {
        return [
            'operation_type' => $this->operationType,
            'status' => $this->status->value,
            'url' => Route::has('app.core.bulk_operations.show')
                ? route('app.core.bulk_operations.show', ['bulkOperation' => $this->bulkOperationUuid], false)
                : null,
        ];
    }

    /**
     * @return array{type: string, id: int}
     */
    public function notificationSource(): array
    {
        return ['type' => 'bulk_operation', 'id' => $this->bulkOperationId];
    }
}
