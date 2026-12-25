<?php

declare(strict_types=1);

namespace Modules\Document\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

final class DocumentReissued implements ShouldDispatchAfterCommit
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly int $organizationId,
        public readonly int $branchId,
        public readonly int $oldDocumentId,
        public readonly string $oldDocumentUuid,
        public readonly int $newDocumentId,
        public readonly string $newDocumentUuid,
        public readonly string $documentType,
        public readonly string $newSerialNo,
        public readonly int $actorId,
        public readonly string $reason,
    ) {}
}
