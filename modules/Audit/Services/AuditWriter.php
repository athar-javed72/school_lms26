<?php

declare(strict_types=1);

namespace Modules\Audit\Services;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Modules\Audit\Masking\ValueMasker;
use Modules\Audit\Models\AuditLog;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Support\CorrelationId;
use Modules\Core\Tenancy\TenantContext;

final class AuditWriter implements AuditRecorder
{
    public function __construct(
        private readonly ValueMasker $masker,
    ) {}

    public function record(AuditEntry $entry): void
    {
        $context = app(TenantContext::class);
        $requestObj = app()->bound('request') ? request() : null;

        /** @var list<string> $extraMaskedFields */
        $extraMaskedFields = is_array($entry->metadata['masked_fields'] ?? null)
            ? array_values(array_filter(
                $entry->metadata['masked_fields'],
                static fn (mixed $item): bool => is_string($item) && $item !== '',
            ))
            : [];

        $organizationId = $context->organizationId
            ?? (isset($entry->metadata['organization_id']) && is_numeric($entry->metadata['organization_id'])
                ? (int) $entry->metadata['organization_id']
                : null);

        $branchId = $context->activeBranchId
            ?? (isset($entry->metadata['branch_id']) && is_numeric($entry->metadata['branch_id'])
                ? (int) $entry->metadata['branch_id']
                : null);

        $authUserId = Auth::hasUser() ? Auth::id() : null;
        $userId = $context->userId
            ?? (is_numeric($authUserId) ? (int) $authUserId : null)
            ?? (isset($entry->metadata['user_id']) && is_numeric($entry->metadata['user_id'])
                ? (int) $entry->metadata['user_id']
                : null);

        $impersonatorUserId = $context->impersonatorId
            ?? (isset($entry->metadata['impersonator_user_id']) && is_numeric($entry->metadata['impersonator_user_id'])
                ? (int) $entry->metadata['impersonator_user_id']
                : null);

        $correlationId = $context->correlationId
            ?? (isset($entry->metadata['correlation_id']) && is_string($entry->metadata['correlation_id'])
                ? $entry->metadata['correlation_id']
                : CorrelationId::current());

        $userAgent = $requestObj?->userAgent();

        $maskedNewValues = $this->masker->mask($entry->newValues, $extraMaskedFields);
        $importJobId = $entry->metadata['import_job_id'] ?? Context::get('import_job_id');
        if (is_numeric($importJobId) && (int) $importJobId > 0) {
            $maskedNewValues = $maskedNewValues ?? [];
            $maskedNewValues['import_job_id'] = (int) $importJobId;
        }

        AuditLog::query()->create([
            'uuid' => (string) Str::ulid(),
            'organization_id' => $organizationId,
            'branch_id' => $branchId,
            'user_id' => $userId,
            'impersonator_user_id' => $impersonatorUserId,
            'action' => mb_substr($entry->action, 0, 100),
            'module' => mb_substr($entry->module, 0, 40),
            'auditable_type' => $entry->auditableType !== null ? mb_substr($entry->auditableType, 0, 40) : null,
            'auditable_id' => $entry->auditableId,
            'auditable_uuid' => $entry->auditableUuid !== null ? mb_substr($entry->auditableUuid, 0, 26) : null,
            'old_values' => $this->masker->mask($entry->oldValues, $extraMaskedFields),
            'new_values' => $maskedNewValues,
            'reason' => $entry->reason !== null ? mb_substr($entry->reason, 0, 500) : null,
            'ip_address' => $requestObj?->ip(),
            'user_agent' => $userAgent !== null && $userAgent !== '' ? mb_substr($userAgent, 0, 500) : null,
            'correlation_id' => $correlationId !== '' ? substr($correlationId, 0, 26) : null,
            'created_at' => now(),
        ]);
    }
}
