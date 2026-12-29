<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use Illuminate\Bus\Batch;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\Core\Enums\BulkOperationStatus;
use Modules\Core\Events\BulkOperationCompleted;
use Modules\Core\Models\BulkOperation;
use Modules\Core\Models\StoredFile;
use Modules\Core\Tenancy\Tenancy;

final class BulkOperationRunner
{
    /**
     * @param  list<object>  $jobs
     * @param  array<string, mixed>  $parameters
     */
    public function start(
        string $operationType,
        int $userId,
        int $totalItems,
        array $jobs,
        array $parameters = [],
        ?int $branchId = null,
        string $queue = 'bulk',
    ): BulkOperation {
        $organizationId = Tenancy::current()->requireOrganization();

        /** @var BulkOperation $operation */
        $operation = BulkOperation::query()->create([
            'operation_type' => $operationType,
            'user_id' => $userId,
            'branch_id' => $branchId,
            'parameters' => $parameters,
            'status' => BulkOperationStatus::Pending,
            'total_items' => max(0, $totalItems),
            'processed_items' => 0,
            'failed_items' => 0,
            'created_by' => $userId,
            'updated_by' => $userId,
        ]);

        $operationId = $operation->id;

        if ($jobs === []) {
            $operation->status = BulkOperationStatus::Completed;
            $operation->started_at = now()->toImmutable();
            $operation->finished_at = now()->toImmutable();
            $operation->save();

            event(new BulkOperationCompleted(
                organizationId: $organizationId,
                bulkOperationId: $operation->id,
                bulkOperationUuid: $operation->uuid,
                operationType: $operation->operation_type,
                status: $operation->status,
                userId: $operation->user_id,
                resultFileId: $operation->result_file_id,
            ));

            return $operation;
        }

        $operation->status = BulkOperationStatus::Running;
        $operation->started_at = now()->toImmutable();
        $operation->save();

        return $this->dispatchBatch($operation, $jobs, $queue);
    }

    /**
     * Create a Pending BulkOperation row so per-item jobs can capture its exact ID before dispatch.
     *
     * @param  array<string, mixed>  $parameters
     * @param  array<string, mixed>|null  $initialSummary
     */
    public function createPending(
        string $operationType,
        int $userId,
        int $totalItems,
        array $parameters = [],
        ?int $branchId = null,
        ?array $initialSummary = null,
    ): BulkOperation {
        Tenancy::current()->requireOrganization();

        /** @var BulkOperation $operation */
        $operation = BulkOperation::query()->create([
            'operation_type' => $operationType,
            'user_id' => $userId,
            'branch_id' => $branchId,
            'parameters' => $parameters,
            'status' => BulkOperationStatus::Pending,
            'total_items' => max(0, $totalItems),
            'processed_items' => 0,
            'failed_items' => 0,
            'summary' => $initialSummary,
            'created_by' => $userId,
            'updated_by' => $userId,
        ]);

        return $operation;
    }

    /**
     * Dispatch a batch of jobs bound to an existing Pending BulkOperation row.
     *
     * @param  list<object>  $jobs
     */
    public function dispatchForOperation(
        BulkOperation $operation,
        array $jobs,
        string $queue = 'bulk',
    ): BulkOperation {
        $organizationId = Tenancy::current()->requireOrganization();
        $operation->total_items = count($jobs);

        if ($jobs === []) {
            $operation->status = BulkOperationStatus::Completed;
            $operation->started_at = now()->toImmutable();
            $operation->finished_at = now()->toImmutable();
            $operation->save();

            event(new BulkOperationCompleted(
                organizationId: $organizationId,
                bulkOperationId: $operation->id,
                bulkOperationUuid: $operation->uuid,
                operationType: $operation->operation_type,
                status: $operation->status,
                userId: $operation->user_id,
                resultFileId: $operation->result_file_id,
            ));

            return $operation;
        }

        $operation->status = BulkOperationStatus::Running;
        $operation->started_at = now()->toImmutable();
        $operation->save();

        return $this->dispatchBatch($operation, $jobs, $queue);
    }

    /**
     * @param  list<object>  $jobs
     */
    private function dispatchBatch(BulkOperation $operation, array $jobs, string $queue): BulkOperation
    {
        $organizationId = Tenancy::current()->requireOrganization();
        $operationId = $operation->id;
        $operationType = $operation->operation_type;

        $batch = Bus::batch($jobs)
            ->name("{$operationType}:org:{$organizationId}:op:{$operationId}")
            ->onQueue($queue)
            ->allowFailures()
            ->finally(static function (Batch $batch) use ($organizationId, $operationId): void {
                $previous = Tenancy::current()->snapshot();
                Tenancy::actAs($organizationId);

                try {
                    /** @var BulkOperation|null $op */
                    $op = BulkOperation::query()->find($operationId);
                    if ($op === null) {
                        return;
                    }

                    $status = self::resolveFinalStatus($op, $batch);
                    $op->status = $status;
                    $op->finished_at = now()->toImmutable();
                    $op->save();

                    event(new BulkOperationCompleted(
                        organizationId: $organizationId,
                        bulkOperationId: $op->id,
                        bulkOperationUuid: $op->uuid,
                        operationType: $op->operation_type,
                        status: $op->status,
                        userId: $op->user_id,
                        resultFileId: $op->result_file_id,
                    ));
                } finally {
                    Tenancy::current()->restore($previous);
                }
            })
            ->dispatch();

        $operation->refresh();
        $operation->job_batch_id = $batch->id;
        $operation->save();

        return $operation;
    }

    /**
     * @param  array<string, mixed>|null  $summaryMerge
     */
    public function recordChunkProgress(
        BulkOperation|int $operation,
        int $processedDelta,
        int $failedDelta = 0,
        ?array $summaryMerge = null,
    ): BulkOperation {
        Tenancy::current()->requireOrganization();
        $operationId = $operation instanceof BulkOperation ? $operation->id : $operation;

        return DB::transaction(function () use ($operationId, $processedDelta, $failedDelta, $summaryMerge): BulkOperation {
            /** @var BulkOperation $row */
            $row = BulkOperation::query()
                ->whereKey($operationId)
                ->lockForUpdate()
                ->firstOrFail();

            $row->processed_items += max(0, $processedDelta);
            $row->failed_items += max(0, $failedDelta);

            if ($summaryMerge !== null) {
                $row->summary = array_merge($row->summary ?? [], $summaryMerge);
            }

            $row->save();

            return $row;
        });
    }

    public function attachResultFile(BulkOperation $operation, StoredFile $resultFile): BulkOperation
    {
        $operation->result_file_id = $resultFile->id;
        $operation->save();

        return $operation;
    }

    /**
     * @param  array<string, mixed>|null  $summary
     */
    public function markFinished(
        BulkOperation $operation,
        ?array $summary = null,
        ?StoredFile $resultFile = null,
    ): BulkOperation {
        $organizationId = Tenancy::current()->requireOrganization();

        $operation->refresh();

        if ($summary !== null) {
            $operation->summary = array_merge($operation->summary ?? [], $summary);
        }

        if ($resultFile !== null) {
            $operation->result_file_id = $resultFile->id;
        }

        $operation->status = self::resolveFinalStatus($operation);
        $operation->finished_at = now()->toImmutable();
        $operation->save();

        event(new BulkOperationCompleted(
            organizationId: $organizationId,
            bulkOperationId: $operation->id,
            bulkOperationUuid: $operation->uuid,
            operationType: $operation->operation_type,
            status: $operation->status,
            userId: $operation->user_id,
            resultFileId: $operation->result_file_id,
        ));

        return $operation;
    }

    private static function resolveFinalStatus(BulkOperation $operation, ?Batch $batch = null): BulkOperationStatus
    {
        if ($batch !== null && $batch->cancelled()) {
            return BulkOperationStatus::Cancelled;
        }

        $hasFailures = $operation->failed_items > 0 || ($batch !== null && $batch->hasFailures());

        if (! $hasFailures) {
            return BulkOperationStatus::Completed;
        }

        $succeededItems = max(0, $operation->processed_items - $operation->failed_items);

        return $succeededItems > 0
            ? BulkOperationStatus::CompletedWithErrors
            : BulkOperationStatus::Failed;
    }
}
