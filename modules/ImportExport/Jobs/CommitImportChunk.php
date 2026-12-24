<?php

declare(strict_types=1);

namespace Modules\ImportExport\Jobs;

use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Core\Concerns\DispatchesWithTenant;
use Modules\Core\Data\ImportExport\CreatedRecordRef;
use Modules\Core\Data\ImportExport\ImportContext;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Services\BulkOperationRunner;
use Modules\ImportExport\Enums\ImportJobRowStatus;
use Modules\ImportExport\Models\ImportJob;
use Modules\ImportExport\Models\ImportJobRow;
use Modules\ImportExport\Services\ImportRegistry;
use Throwable;

/**
 * Commits one chunk (default 200 rows) inside a single DB transaction.
 * Failure in one chunk rolls back only that chunk and marks its rows failed
 * so all other chunks continue committing.
 */
final class CommitImportChunk implements ShouldQueue
{
    use Batchable;
    use Dispatchable;
    use DispatchesWithTenant;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 900;

    /**
     * @param  list<int>  $rowIds
     */
    public function __construct(
        public readonly int $importJobId,
        public readonly array $rowIds,
        public readonly ?int $bulkOperationId = null,
    ) {
        $this->onQueue('imports');
        $this->captureTenantContext();
    }

    public function handle(ImportRegistry $registry, BulkOperationRunner $bulkRunner): void
    {
        if ($this->rowIds === []) {
            return;
        }

        $job = ImportJob::query()->find($this->importJobId);
        if (! $job instanceof ImportJob) {
            return;
        }

        $definition = $registry->get($job->import_type);
        $options = $job->options;

        $context = new ImportContext(
            organizationId: (int) $job->organization_id,
            branchId: $job->branch_id,
            userId: (int) $job->user_id,
            importJobId: (int) $job->id,
            importJobUuid: $job->uuid,
            dateFormat: is_string($options['date_format'] ?? null) ? $options['date_format'] : 'Y-m-d',
            duplicateMode: is_string($options['duplicate_mode'] ?? null) ? $options['duplicate_mode'] : 'skip',
            updateExisting: (bool) ($options['update_existing'] ?? false) && $definition->supportsUpdateMode(),
            locale: is_string($options['locale'] ?? null) ? $options['locale'] : 'en',
            options: $options,
        );

        $rows = ImportJobRow::query()
            ->where('import_job_id', $job->id)
            ->whereIn('id', $this->rowIds)
            ->whereIn('status', [ImportJobRowStatus::Valid, ImportJobRowStatus::Warning])
            ->orderBy('row_number')
            ->get();

        if ($rows->isEmpty()) {
            return;
        }

        /** @var list<array{ref: CreatedRecordRef, data: array<string, mixed>}> $committed */
        $committed = [];
        $previousImportJobId = Context::get('import_job_id');
        $previousLocale = app()->getLocale();
        app()->setLocale($context->locale);
        Context::add('import_job_id', (int) $job->id);

        try {
            DB::transaction(static function () use ($rows, $definition, $context, &$committed): void {
                foreach ($rows as $row) {
                    $payload = $row->data;
                    /** @var array<string, mixed> $mapped */
                    $mapped = is_array($payload['mapped'] ?? null) ? $payload['mapped'] : $payload;

                    $ref = $definition->commitRow($mapped, $context);

                    $row->status = ImportJobRowStatus::Imported;
                    $row->created_record_type = mb_substr($ref->type, 0, 40);
                    $row->created_record_id = $ref->id;
                    $row->save();

                    $committed[] = ['ref' => $ref, 'data' => $mapped];
                }
            });

            foreach ($committed as $item) {
                try {
                    $definition->afterCommitRow($item['ref'], $item['data'], $context);
                } catch (Throwable $afterError) {
                    Log::warning('Import afterCommitRow hook failed', [
                        'import_job_id' => $job->id,
                        'record_type' => $item['ref']->type,
                        'record_id' => $item['ref']->id,
                        'error' => $afterError->getMessage(),
                    ]);
                }
            }

            if ($this->bulkOperationId !== null) {
                $bulkRunner->recordChunkProgress($this->bulkOperationId, count($committed), 0);
            }
        } catch (Throwable $e) {
            $reason = $e instanceof DomainRuleViolation
                ? $e->getMessage()
                : __('import_export::errors.chunk_failed', [], $context->locale);

            Log::error('Import chunk rolled back', [
                'import_job_id' => $job->id,
                'row_count' => $rows->count(),
                'error' => $e->getMessage(),
            ]);

            foreach ($rows as $row) {
                $messages = is_array($row->messages) ? $row->messages : ['errors' => [], 'warnings' => []];
                $errors = is_array($messages['errors'] ?? null) ? $messages['errors'] : [];
                $errors[] = ['column' => null, 'message' => $reason];
                $messages['errors'] = $errors;

                $row->status = ImportJobRowStatus::Error;
                $row->messages = $messages;
                $row->created_record_type = null;
                $row->created_record_id = null;
                $row->save();
            }

            if ($this->bulkOperationId !== null) {
                $bulkRunner->recordChunkProgress($this->bulkOperationId, $rows->count(), $rows->count());
            }
        } finally {
            app()->setLocale($previousLocale);
            if ($previousImportJobId !== null) {
                Context::add('import_job_id', $previousImportJobId);
            } else {
                Context::forget('import_job_id');
            }
        }
    }
}
