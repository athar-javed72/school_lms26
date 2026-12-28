<?php

declare(strict_types=1);

namespace Modules\Document\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

final class DocumentRevoked implements ShouldDispatchAfterCommit
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly int $organizationId,
        public readonly int $branchId,
        public readonly int $issuedDocumentId,
        public readonly string $issuedDocumentUuid,
        public readonly string $documentType,
        public readonly string $serialNo,
        public readonly int $actorId,
        public readonly string $reason,
    ) {}
}
