<?php

declare(strict_types=1);

namespace Modules\ImportExport\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Services\ImpersonationGuard;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Models\User;
use Modules\ImportExport\Enums\ExportFormat;
use Modules\ImportExport\Enums\ExportJobStatus;
use Modules\ImportExport\Jobs\BuildExport;
use Modules\ImportExport\Models\ExportJob;
use Modules\ImportExport\Services\ExportRegistry;

final class QueueExportJob
{
    public function __construct(
        private readonly ExportRegistry $registry,
        private readonly ImpersonationGuard $impersonation,
        private readonly AuditRecorder $auditRecorder,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function execute(
        User $actor,
        string $exportType,
        ExportFormat $format,
        array $filters = [],
        string $locale = 'en',
    ): ExportJob {
        if (! $this->registry->has($exportType)) {
            throw new DomainRuleViolation(
                errorCode: 'import_export.unknown_export_type',
                translationKey: 'import_export::errors.unknown_export_type',
            );
        }

        $definition = $this->registry->get($exportType);
        if (! in_array($format->value, $definition->formats(), true)) {
            throw new DomainRuleViolation(
                errorCode: 'import_export.unsupported_export_format',
                translationKey: 'import_export::errors.unsupported_export_format',
            );
        }

        $organizationId = Tenancy::current()->requireOrganization();
        $branchId = Tenancy::current()->activeBranchId;
        $masksRestricted = $this->impersonation->masksRestricted();

        $sanitizedFilters = [];
        foreach ($filters as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            if (is_scalar($value)) {
                $sanitizedFilters[$key] = (string) $value;
            }
        }

        $job = DB::transaction(function () use (
            $actor,
            $exportType,
            $format,
            $sanitizedFilters,
            $branchId,
            $organizationId,
        ): ExportJob {
            /** @var ExportJob $exportJob */
            $exportJob = ExportJob::query()->create([
                'export_type' => $exportType,
                'user_id' => (int) $actor->id,
                'branch_id' => $branchId,
                'filters' => $sanitizedFilters,
                'format' => $format,
                'status' => ExportJobStatus::Queued,
                'created_by' => (int) $actor->id,
                'updated_by' => (int) $actor->id,
            ]);

            $this->auditRecorder->record(new AuditEntry(
                action: 'import_export.export_job.queued',
                module: 'import_export',
                auditableType: 'export_job',
                auditableId: (int) $exportJob->id,
                auditableUuid: $exportJob->uuid,
                newValues: [
                    'export_type' => $exportJob->export_type,
                    'format' => $exportJob->format->value,
                    'filters' => $sanitizedFilters,
                ],
                metadata: [
                    'organization_id' => $organizationId,
                    'user_id' => (int) $actor->id,
                ],
            ));

            return $exportJob;
        });

        BuildExport::dispatch(
            exportJobId: (int) $job->id,
            locale: $locale === 'ur' ? 'ur' : 'en',
            masksRestricted: $masksRestricted,
        )->afterCommit();

        return $job;
    }
}
