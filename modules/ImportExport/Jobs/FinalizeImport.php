<?php

declare(strict_types=1);

namespace Modules\ImportExport\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Core\Concerns\DispatchesWithTenant;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Models\BulkOperation;
use Modules\Core\Services\BulkOperationRunner;
use Modules\ImportExport\Enums\ImportJobRowStatus;
use Modules\ImportExport\Enums\ImportJobStatus;
use Modules\ImportExport\Events\ImportCompleted;
use Modules\ImportExport\Models\ImportJob;
use Modules\ImportExport\Models\ImportJobRow;
use Modules\ImportExport\Services\ErrorFileBuilder;

final class FinalizeImport implements ShouldQueue
{
    use Dispatchable;
    use DispatchesWithTenant;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(
        public readonly int $importJobId,
    ) {
        $this->onQueue('imports');
        $this->captureTenantContext();
    }

    public function handle(
        ErrorFileBuilder $errorFileBuilder,
        BulkOperationRunner $bulkRunner,
        AuditRecorder $auditRecorder,
    ): void {
        $job = ImportJob::query()->find($this->importJobId);
        if (! $job instanceof ImportJob) {
            return;
        }

        $importedCount = ImportJobRow::query()
            ->where('import_job_id', $job->id)
            ->where('status', ImportJobRowStatus::Imported)
            ->count();

        $errorCount = ImportJobRow::query()
            ->where('import_job_id', $job->id)
            ->where('status', ImportJobRowStatus::Error)
            ->count();

        $warningCount = ImportJobRow::query()
            ->where('import_job_id', $job->id)
            ->where('status', ImportJobRowStatus::Warning)
            ->count();

        $errorFile = $errorCount > 0 ? $errorFileBuilder->build($job) : null;

        $status = match (true) {
            $errorCount === 0 => ImportJobStatus::Completed,
            $importedCount > 0 => ImportJobStatus::CompletedWithErrors,
            default => ImportJobStatus::Failed,
        };

        $job->imported_rows = $importedCount;
        $job->error_rows = $errorCount;
        $job->warning_rows = $warningCount;
        $job->error_file_id = $errorFile?->id;
        $job->status = $status;
        $job->finished_at = now('UTC')->toImmutable();
        $job->save();

        if ($job->bulk_operation_id !== null) {
            $operation = BulkOperation::query()->find($job->bulk_operation_id);
            if ($operation instanceof BulkOperation) {
                $bulkRunner->markFinished(
                    operation: $operation,
                    summary: [
                        'imported_rows' => $importedCount,
                        'error_rows' => $errorCount,
                        'status' => $status->value,
                    ],
                    resultFile: $errorFile,
                );
            }
        }

        $auditRecorder->record(new AuditEntry(
            action: 'import_export.import_job.completed',
            module: 'import_export',
            auditableType: 'import_job',
            auditableId: (int) $job->id,
            auditableUuid: $job->uuid,
            newValues: [
                'import_type' => $job->import_type,
                'status' => $status->value,
                'total_rows' => $job->total_rows,
                'imported_rows' => $importedCount,
                'error_rows' => $errorCount,
            ],
            metadata: [
                'organization_id' => (int) $job->organization_id,
                'import_job_id' => (int) $job->id,
                'user_id' => (int) $job->user_id,
            ],
        ));

        event(new ImportCompleted(
            organizationId: (int) $job->organization_id,
            importJobId: (int) $job->id,
            importJobUuid: $job->uuid,
            importType: $job->import_type,
            status: $status,
            userId: (int) $job->user_id,
            importedRows: $importedCount,
            errorRows: $errorCount,
        ));
    }
}
