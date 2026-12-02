<?php

declare(strict_types=1);

namespace Modules\Core\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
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
}
