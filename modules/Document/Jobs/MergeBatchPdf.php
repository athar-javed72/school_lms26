<?php

declare(strict_types=1);

namespace Modules\Document\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Modules\Core\Concerns\DispatchesWithTenant;
use Modules\Core\Jobs\Middleware\TenantAware;
use Modules\Core\Models\BulkOperation;
use Modules\Core\Models\StoredFile;
use Modules\Core\Services\BulkOperationRunner;
use Modules\Core\Tenancy\Tenancy;
use Modules\Document\Actions\RenderDocumentBatch;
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

        $finalMergeStartNs = hrtime(true);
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
        $finalMergeMs = round((hrtime(true) - $finalMergeStartNs) / 1_000_000.0, 2);

        $provideMsSum = 0.0;
        $composeMsSum = 0.0;
        $renderMsSum = 0.0;
        $chunkMergeMsSum = 0.0;
        $fallbackChunkCount = 0;
        foreach ($chunks as $chunkMeta) {
            $provideMsSum += is_numeric($chunkMeta['provide_ms'] ?? null) ? (float) $chunkMeta['provide_ms'] : 0.0;
            $composeMsSum += is_numeric($chunkMeta['compose_ms'] ?? null) ? (float) $chunkMeta['compose_ms'] : 0.0;
            $renderMsSum += is_numeric($chunkMeta['render_ms'] ?? null) ? (float) $chunkMeta['render_ms'] : 0.0;
            $chunkMergeMsSum += is_numeric($chunkMeta['merge_ms'] ?? null) ? (float) $chunkMeta['merge_ms'] : 0.0;
            if (! empty($chunkMeta['used_per_document_fallback'])) {
                $fallbackChunkCount++;
            }
        }

        $now = now('UTC');
        $wallMs = $operation->started_at !== null
            ? max(0.0, round($operation->started_at->diffInMilliseconds($now, true), 2))
            : round($provideMsSum + $composeMsSum + $renderMsSum + $chunkMergeMsSum + $finalMergeMs, 2);

        $retentionMonths = is_numeric($parameters['retention_months'] ?? null)
            ? (int) $parameters['retention_months']
            : 13;
        $retainUntil = is_string($parameters['retain_until'] ?? null)
            ? $parameters['retain_until']
            : $now->addMonths($retentionMonths)->toIso8601String();

        $finalSummary = [
            'chunks' => array_values($chunks),
            'chunk_count' => count($chunks),
            'fallback_chunk_count' => $fallbackChunkCount,
            'failed_subjects' => is_array($summary['failed_subjects'] ?? null) ? array_values($summary['failed_subjects']) : [],
            'prerendered' => true,
            'retention_months' => $retentionMonths,
            'retain_until' => $retainUntil,
            'merged_file_uuid' => $mergedFile?->uuid,
            'merged_at' => $now->toIso8601String(),
            'timings' => [
                'provide_ms' => round($provideMsSum, 2),
                'compose_ms' => round($composeMsSum, 2),
                'render_ms' => round($renderMsSum, 2),
                'chunk_merge_ms' => round($chunkMergeMsSum, 2),
                'final_merge_ms' => $finalMergeMs,
                'merge_ms' => round($chunkMergeMsSum + $finalMergeMs, 2),
                'wall_ms' => $wallMs,
            ],
        ];

        $bulkRunner->markFinished($operation, $finalSummary, $mergedFile);

        $organizationId = Tenancy::current()->organizationId ?? $operation->organization_id;
        if ($organizationId > 0) {
            Cache::forget(RenderDocumentBatch::contextCacheKey($organizationId, (int) $operation->id));
        }
    }
}
