<?php

declare(strict_types=1);

namespace Modules\Audit\Contributions;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Audit\Masking\ValueMasker;
use Modules\Audit\Models\AuditLog;
use Modules\Audit\Queries\AuditLogQuery;
use Modules\Core\Contracts\ImportExport\ExportDefinition;
use Modules\Core\Data\ImportExport\ExportColumn;
use Modules\Core\Data\ImportExport\ExportContext;

final class AuditLogExportDefinition implements ExportDefinition
{
    public function __construct(
        private readonly AuditLogQuery $query,
        private readonly ValueMasker $masker,
    ) {}

    public function key(): string
    {
        return 'audit_log';
    }

    public function permission(): string
    {
        return 'audit.log.export';
    }

    public function labelKey(): string
    {
        return 'audit::screens.export.label';
    }

    public function columns(): array
    {
        return [
            new ExportColumn('created_at', 'Timestamp (UTC)', 'وقت (UTC)'),
            new ExportColumn('user_id', 'Actor user ID', 'صارف آئی ڈی'),
            new ExportColumn('module', 'Module', 'ماڈیول'),
            new ExportColumn('action', 'Action', 'عمل'),
            new ExportColumn('auditable_type', 'Record type', 'ریکارڈ کی قسم'),
            new ExportColumn('auditable_uuid', 'Record UUID', 'ریکارڈ شناخت'),
            new ExportColumn('reason', 'Reason', 'وجہ'),
            new ExportColumn('ip_address', 'IP address', 'آئی پی پتہ'),
            new ExportColumn('correlation_id', 'Correlation ID', 'ربط کی شناخت'),
            new ExportColumn('old_values', 'Before (masked)', 'پہلے (مخفی)', maskType: 'payload_mask', fullViewPermission: null),
            new ExportColumn('new_values', 'After (masked)', 'بعد (مخفی)', maskType: 'payload_mask', fullViewPermission: null),
        ];
    }

    public function formats(): array
    {
        return ['xlsx', 'csv'];
    }

    public function normalizeFilters(array $rawFilters, ExportContext $context): array
    {
        $allowed = ['user', 'module', 'action', 'record', 'ip', 'from', 'to'];
        $clean = [];

        foreach ($allowed as $key) {
            $value = $rawFilters[$key] ?? null;
            if (is_scalar($value) && trim((string) $value) !== '') {
                $clean[$key] = trim((string) $value);
            }
        }

        return $clean;
    }

    public function query(array $filters, ExportContext $context): Builder
    {
        return $this->query->build($context->organizationId, $filters);
    }

    public function mapRow(Model $record, ExportContext $context): array
    {
        /** @var AuditLog $record */
        $maskedOld = $this->masker->mask($record->old_values);
        $maskedNew = $this->masker->mask($record->new_values);

        return [
            'created_at' => $record->created_at->toIso8601String(),
            'user_id' => $record->user_id,
            'module' => $record->module,
            'action' => $record->action,
            'auditable_type' => $record->auditable_type,
            'auditable_uuid' => $record->auditable_uuid,
            'reason' => $record->reason,
            'ip_address' => $record->ip_address,
            'correlation_id' => $record->correlation_id,
            'old_values' => $maskedOld !== null ? (string) json_encode($maskedOld, JSON_UNESCAPED_UNICODE) : null,
            'new_values' => $maskedNew !== null ? (string) json_encode($maskedNew, JSON_UNESCAPED_UNICODE) : null,
        ];
    }
}
