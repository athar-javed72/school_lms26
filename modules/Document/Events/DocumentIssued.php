<?php

declare(strict_types=1);

namespace Modules\Document\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

final class DocumentIssued implements ShouldDispatchAfterCommit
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
        public readonly string $verificationCode,
        public readonly string $subjectType,
        public readonly int $subjectId,
        public readonly int $issuedBy,
    ) {}
}
