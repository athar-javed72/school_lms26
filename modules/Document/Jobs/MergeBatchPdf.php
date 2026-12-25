<?php

declare(strict_types=1);

namespace Modules\Document\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Modules\Core\Concerns\DispatchesWithTenant;
use Modules\Core\Jobs\Middleware\TenantAware;
use Modules\Core\Models\BulkOperation;
use Modules\Core\Models\StoredFile;
use Modules\Core\Services\BulkOperationRunner;
use Modules\Document\Contracts\PdfRenderer;
use Modules\Document\Services\DocumentPdfStorage;

/**
 * Merges rendered chunk PDFs for a batch operation into one pre-rendered PDF (DEC-215)
 * and finalizes the BulkOperation record with retention metadata and failure summary.
 */
final class MergeBatchPdf implements ShouldQueue
{
    use Dispatchable;
    use DispatchesWithTenant;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 2;

    public int $timeout = 300;

    public function __construct(
        public readonly int $bulkOperationId,
    ) {
        $this->onQueue('documents');
        $this->captureTenantContext();
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        $orgKey = $this->tenantOrganizationId ?? 0;

        return [
            new TenantAware,
            (new WithoutOverlapping("doc-merge:{$orgKey}:{$this->bulkOperationId}"))->releaseAfter(5),
        ];
    }

    public function handle(
        PdfRenderer $pdfRenderer,
        DocumentPdfStorage $pdfStorage,
        BulkOperationRunner $bulkRunner,
    ): void {
        /** @var BulkOperation|null $operation */
        $operation = BulkOperation::query()->find($this->bulkOperationId);
        if ($operation === null) {
            return;
        }

        $summary = is_array($operation->summary) ? $operation->summary : [];
        $parameters = $operation->parameters;

        /** @var array<int|string, array<string, mixed>> $chunks */
        $chunks = is_array($summary['chunks'] ?? null) ? $summary['chunks'] : [];
        ksort($chunks, SORT_NUMERIC);

        /** @var list<string> $chunkBytes */
        $chunkBytes = [];
        foreach ($chunks as $chunkMeta) {
            $storedFileId = $chunkMeta['stored_file_id'] ?? null;
            if (! is_numeric($storedFileId)) {
                continue;
            }

            /** @var StoredFile|null $chunkFile */
            $chunkFile = StoredFile::query()->find((int) $storedFileId);
            if ($chunkFile === null) {
                continue;
            }

            $chunkBytes[] = $pdfStorage->readBytes($chunkFile);
        }

        $mergedFile = null;
        if ($chunkBytes !== []) {
            $mergedBytes = count($chunkBytes) === 1
                ? $chunkBytes[0]
                : $pdfRenderer->merge($chunkBytes);

            $docType = is_string($parameters['document_type'] ?? null) ? $parameters['document_type'] : 'document';
            $scopeLabel = is_string($parameters['batch_scope'] ?? null) && $parameters['batch_scope'] !== ''
                ? '-'.preg_replace('/[^A-Za-z0-9_-]+/', '-', $parameters['batch_scope'])
                : '';

            $mergedFile = $pdfStorage->storePdfBytes(
                pdfBytes: $mergedBytes,
                originalName: "{$docType}{$scopeLabel}-batch-{$operation->id}.pdf",
                attachable: $operation,
                collection: 'merged_pdf',
                userId: $operation->user_id,
            );
        }

        $retentionMonths = is_numeric($parameters['retention_months'] ?? null)
            ? (int) $parameters['retention_months']
            : 13;
        $retainUntil = is_string($parameters['retain_until'] ?? null)
            ? $parameters['retain_until']
            : now('UTC')->addMonths($retentionMonths)->toIso8601String();

        $finalSummary = [
            'chunks' => array_values($chunks),
            'chunk_count' => count($chunks),
            'failed_subjects' => is_array($summary['failed_subjects'] ?? null) ? array_values($summary['failed_subjects']) : [],
            'prerendered' => true,
            'retention_months' => $retentionMonths,
            'retain_until' => $retainUntil,
            'merged_file_uuid' => $mergedFile?->uuid,
            'merged_at' => now('UTC')->toIso8601String(),
        ];

        $bulkRunner->markFinished($operation, $finalSummary, $mergedFile);
    }
}
