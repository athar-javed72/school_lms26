<?php

declare(strict_types=1);

namespace Modules\Core\Contracts\Audit;

use Modules\Core\Data\AuditEntry;

interface AuditRecorder
{
    public function record(AuditEntry $entry): void;
}
