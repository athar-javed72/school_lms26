<?php

declare(strict_types=1);

namespace Modules\Core\Data;

final readonly class AuditEntry
{
    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public string $action,
        public string $module,
        public ?string $auditableType = null,
        public ?int $auditableId = null,
        public ?string $auditableUuid = null,
        public ?array $oldValues = null,
        public ?array $newValues = null,
        public ?string $reason = null,
        public array $metadata = [],
    ) {}
}
