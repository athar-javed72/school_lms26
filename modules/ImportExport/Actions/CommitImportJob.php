<?php

declare(strict_types=1);

namespace Modules\ImportExport\Actions;

use Illuminate\Bus\Batch;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Enums\BulkOperationStatus;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Models\BulkOperation;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Models\User;
use Modules\ImportExport\Enums\ImportJobRowStatus;
use Modules\ImportExport\Enums\ImportJobStatus;
use Modules\ImportExport\Jobs\CommitImportChunk;
use Modules\ImportExport\Jobs\FinalizeImport;
use Modules\ImportExport\Models\ImportJob;
use Modules\ImportExport\Models\ImportJobRow;

final class CommitImportJob
{
    public function __construct(
        private readonly AuditRecorder $auditRecorder,
    ) {}

    public function execute(User $actor, ImportJob $job): ImportJob
    {
        if ($job->status !== ImportJobStatus::Validated) {
            throw new DomainRuleViolation(
                errorCode: 'import_export.not_validated',
                translationKey: 'import_export::errors.not_validated',
            );
        }

        /** @var list<int> $rowIds */
        $rowIds = ImportJobRow::query()
            ->where('import_job_id', $job->id)
            ->whereIn('status', [ImportJobRowStatus::Valid, ImportJobRowStatus::Warning])
            ->orderBy('row_number')
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        $chunkSize = max(1, (int) config('import_export.chunk_size', 200));

        $result = DB::transaction(function () use ($actor, $job, $rowIds): array {
            /** @var BulkOperation $operation */
            $operation = BulkOperation::query()->create([
                'operation_type' => "import_{$job->import_type}",
                'user_id' => (int) $actor->id,
                'branch_id' => $job->branch_id,
                'parameters' => [
                    'import_job_uuid' => $job->uuid,
                    'import_type' => $job->import_type,
                ],
                'status' => BulkOperationStatus::Running,
                'total_items' => count($rowIds),
                'processed_items' => 0,
                'failed_items' => 0,
                'started_at' => now('UTC')->toImmutable(),
                'created_by' => (int) $actor->id,
                'updated_by' => (int) $actor->id,
            ]);

            $job->bulk_operation_id = (int) $operation->id;
            $job->status = ImportJobStatus::Importing;
            $job->started_at = now('UTC')->toImmutable();
            $job->updated_by = (int) $actor->id;
            $job->save();

            $this->auditRecorder->record(new AuditEntry(
                action: 'import_export.import_job.committed',
                module: 'import_export',
                auditableType: 'import_job',
                auditableId: (int) $job->id,
                auditableUuid: $job->uuid,
                newValues: [
                    'import_type' => $job->import_type,
                    'valid_rows' => count($rowIds),
                    'error_rows' => $job->error_rows,
                    'bulk_operation_uuid' => $operation->uuid,
                ],
                metadata: [
                    'organization_id' => (int) $job->organization_id,
                    'import_job_id' => (int) $job->id,
                ],
            ));

            return ['job' => $job, 'operation' => $operation];
        });

        /** @var ImportJob $lockedJob */
        $lockedJob = $result['job'];
        /** @var BulkOperation $operation */
        $operation = $result['operation'];
        $organizationId = (int) $lockedJob->organization_id;
        $importJobId = (int) $lockedJob->id;

        if ($rowIds === []) {
            FinalizeImport::dispatch($importJobId)->afterCommit();

            return $lockedJob;
        }

        $chunks = [];
        foreach (array_chunk($rowIds, $chunkSize) as $chunkIds) {
            $chunks[] = new CommitImportChunk(
                importJobId: $importJobId,
                rowIds: $chunkIds,
                bulkOperationId: (int) $operation->id,
            );
        }

        $batch = Bus::batch($chunks)
            ->name("import:{$lockedJob->import_type}:org:{$organizationId}:job:{$importJobId}")
            ->onQueue('imports')
            ->allowFailures()
            ->finally(static function (Batch $batch) use ($organizationId, $importJobId): void {
                $previous = Tenancy::current()->snapshot();
                Tenancy::actAs($organizationId);

                try {
                    FinalizeImport::dispatch($importJobId);
                } finally {
                    Tenancy::current()->restore($previous);
                    Tenancy::syncLaravelContext(Tenancy::current());
                }
            })
            ->dispatch();

        $operation->job_batch_id = $batch->id;
        $operation->save();

        return $lockedJob->fresh() ?? $lockedJob;
    }
}
