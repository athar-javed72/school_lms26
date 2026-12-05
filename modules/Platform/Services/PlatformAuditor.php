<?php

declare(strict_types=1);

namespace Modules\Platform\Services;

use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Tenancy\TenantContext;

final class PlatformAuditor
{
    public function __construct(
        private readonly AuditRecorder $audit,
        private readonly TenantContext $context,
    ) {}

    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    public function record(
        string $action,
        ?string $auditableType,
        ?int $auditableId,
        ?string $auditableUuid,
        ?array $oldValues,
        ?array $newValues,
        ?string $reason,
    ): void {
        $organizationId = $this->context->organizationId;
        $this->context->organizationId = null;

        try {
            $this->audit->record(new AuditEntry(
                action: $action,
                module: 'platform',
                auditableType: $auditableType,
                auditableId: $auditableId,
                auditableUuid: $auditableUuid,
                oldValues: $oldValues,
                newValues: $newValues,
                reason: $reason,
            ));
        } finally {
            $this->context->organizationId = $organizationId;
        }
    }
}
