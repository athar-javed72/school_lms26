<?php

declare(strict_types=1);

namespace Modules\Document\Jobs;

use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Core\Concerns\DispatchesWithTenant;
use Modules\Core\Models\BulkOperation;
use Modules\Core\Tenancy\Tenancy;
use Modules\Document\Actions\RenderDocumentBatch;
use Modules\Document\Contracts\BatchDocumentDataProvider;
use Modules\Document\Contracts\ConcurrentPdfRenderer;
use Modules\Document\Contracts\PdfRenderer;
use Modules\Document\Data\ComposedDocument;
use Modules\Document\Data\DocumentData;
use Modules\Document\Data\DocumentRenderContext;
use Modules\Document\Enums\DocumentLocaleMode;
use Modules\Document\Models\DocumentTemplate;
use Modules\Document\Services\DocumentComposer;
use Modules\Document\Services\DocumentPdfStorage;
use Modules\Document\Services\DocumentTypeRegistry;
use Modules\Document\Support\PdfPageCounter;
use Modules\Identity\Models\User;
use Throwable;

/**
 * Renders one chunk (default 50 subjects) on the `documents` queue in a single Gotenberg
 * conversion with page-count verification and automatic fallback to per-document rendering
 * when page count differs or the chunk request fails, then records progress on BulkOperation.
 */
final class RenderDocumentChunk implements ShouldQueue
{
    use Batchable;
    use Dispatchable;
    use DispatchesWithTenant;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 2;

    public int $timeout = 300;

    /**
     * @param  list<array{label?: string, key?: string|int, subject: mixed}>  $subjects
     * @param  array<string, mixed>  $options
     */
    public function __construct(
        public readonly int $bulkOperationId,
        public readonly string $documentTypeKey,
        public readonly int $chunkIndex,
        public readonly array $subjects,
        public readonly ?int $templateId = null,
        public readonly ?string $localeMode = null,
        public readonly ?int $institutionId = null,
        public readonly ?int $branchId = null,
        public readonly ?int $actorId = null,
        public readonly array $options = [],
    ) {
        $this->onQueue('documents');
        $this->captureTenantContext();
    }

    public function handle(
        DocumentTypeRegistry $typeRegistry,
        DocumentComposer $composer,
        PdfRenderer $pdfRenderer,
        DocumentPdfStorage $pdfStorage,
    ): void {
        if ($this->subjects === []) {
            return;
        }

        /** @var BulkOperation|null $operation */
        $operation = BulkOperation::query()->find($this->bulkOperationId);
        if ($operation === null) {
            return;
        }

        $chunkStartNs = hrtime(true);
        $organizationId = Tenancy::current()->requireOrganization();
        $cacheKey = RenderDocumentBatch::contextCacheKey($organizationId, $this->bulkOperationId);

        $type = $typeRegistry->get($this->documentTypeKey);
        $provider = $typeRegistry->resolveProvider($type);
        $template = null;
        $cachedContext = Cache::get($cacheKey);
        if (is_array($cachedContext)) {
            $context = DocumentRenderContext::fromArray($cachedContext);
        } else {
            $template = $this->templateId !== null ? DocumentTemplate::query()->find($this->templateId) : null;
            $localeMode = $this->localeMode !== null ? DocumentLocaleMode::tryFrom($this->localeMode) : null;
            $actorName = $this->actorId !== null
                ? User::query()->whereKey($this->actorId)->value('name')
                : null;
            $printedBy = is_string($actorName) && $actorName !== '' ? $actorName : null;

            $context = $composer->prepareContext(
                documentTypeKey: $type->key(),
                template: $template,
                localeMode: $localeMode,
                printedByName: $printedBy,
                institutionId: $this->institutionId,
                branchId: $this->branchId,
                options: $this->options,
            );
            Cache::put($cacheKey, $context->toArray(), RenderDocumentBatch::CONTEXT_CACHE_TTL_SECONDS);
        }

        /** @var list<array{subject: string, chunk_index: int, error: string}> $failedSubjects */
        $failedSubjects = [];
        /** @var list<array{index: int, label: string, composed: ComposedDocument}> $preparedItems */
        $preparedItems = [];

        $provideStartNs = hrtime(true);
        /** @var array<int, DocumentData> $batchData */
        $batchData = [];
        $batchProvided = false;

        if ($provider instanceof BatchDocumentDataProvider) {
            $rawSubjects = [];
            foreach ($this->subjects as $itemIndex => $entry) {
                $rawSubjects[$itemIndex] = $entry['subject'] ?? $entry;
            }

            try {
                $batchData = $provider->provideMany(array_values($rawSubjects), $this->options);
                $batchProvided = true;
            } catch (Throwable) {
                // Fall back to per-subject provide() so only failing subjects are reported.
                $batchProvided = false;
            }
        }
        $provideNs = hrtime(true) - $provideStartNs;

        $composeStartNs = hrtime(true);
        $fallbackProvideNs = 0;
        foreach ($this->subjects as $itemIndex => $entry) {
            $subjectLabel = $this->subjectLabel($entry, $itemIndex);
            $subjectPayload = $entry['subject'] ?? $entry;

            try {
                if ($batchProvided && isset($batchData[$itemIndex])) {
                    $data = $batchData[$itemIndex];
                } else {
                    $p0 = hrtime(true);
                    $data = $provider->provide($subjectPayload, $this->options);
                    $fallbackProvideNs += hrtime(true) - $p0;
                }

                $composed = $composer->composeWithContext(
                    context: $context,
                    data: $data,
                    template: $template,
                );

                $preparedItems[] = [
                    'index' => $itemIndex,
                    'label' => $subjectLabel,
                    'composed' => $composed,
                ];
            } catch (Throwable $e) {
                $this->logSubjectFailure($subjectLabel, $e);
                $failedSubjects[] = [
                    'subject' => $subjectLabel,
                    'chunk_index' => $this->chunkIndex,
                    'error' => mb_substr($e->getMessage(), 0, 240),
                ];
            }
        }
        $provideNs += $fallbackProvideNs;
        $composeNs = max(0, (hrtime(true) - $composeStartNs) - $fallbackProvideNs);

        $renderStartNs = hrtime(true);
        $mergeNs = 0;
        $chunkBytes = null;
        $renderedCount = 0;
        $chunkPageCount = null;
        $usedPerDocumentFallback = false;

        if ($preparedItems !== []) {
            if (count($preparedItems) === 1) {
                $onlyItem = $preparedItems[0];
                try {
                    $chunkBytes = $pdfRenderer->render($onlyItem['composed']->html, $onlyItem['composed']->pdfOptions);
                    $renderedCount = 1;
                    $chunkPageCount = PdfPageCounter::count($chunkBytes);
                } catch (Throwable $e) {
                    $this->logSubjectFailure($onlyItem['label'], $e);
                    $failedSubjects[] = [
                        'subject' => $onlyItem['label'],
                        'chunk_index' => $this->chunkIndex,
                        'error' => mb_substr($e->getMessage(), 0, 240),
                    ];
                }
            } else {
                $expectedPages = count($preparedItems);
                $composedList = array_map(
                    static fn (array $item): ComposedDocument => $item['composed'],
                    $preparedItems,
                );
                $chunkPayload = $composer->composeChunk($context, $composedList);

                try {
                    $candidatePdf = $pdfRenderer->render($chunkPayload['html'], $chunkPayload['options']);
                    $actualPages = PdfPageCounter::count($candidatePdf);
                    if ($actualPages === $expectedPages) {
                        $chunkBytes = $candidatePdf;
                        $renderedCount = $expectedPages;
                        $chunkPageCount = $actualPages;
                    } else {
                        Log::warning('Document batch chunk page count mismatch; falling back to per-document rendering', [
                            'bulk_operation_id' => $this->bulkOperationId,
                            'document_type' => $this->documentTypeKey,
                            'chunk_index' => $this->chunkIndex,
                            'expected_pages' => $expectedPages,
                            'actual_pages' => $actualPages,
                        ]);
                        $usedPerDocumentFallback = true;
                    }
                } catch (Throwable $e) {
                    Log::warning('Document batch chunk conversion failed; falling back to per-document rendering', [
                        'bulk_operation_id' => $this->bulkOperationId,
                        'document_type' => $this->documentTypeKey,
                        'chunk_index' => $this->chunkIndex,
                        'error' => $e->getMessage(),
                    ]);
                    $usedPerDocumentFallback = true;
                }

                if ($usedPerDocumentFallback) {
                    $renderedPdfs = $this->renderPerDocument($pdfRenderer, $preparedItems, $failedSubjects);
                    $renderedCount = count($renderedPdfs);
                    if ($renderedPdfs !== []) {
                        $mergeStartNs = hrtime(true);
                        $chunkBytes = count($renderedPdfs) === 1
                            ? $renderedPdfs[0]
                            : $pdfRenderer->merge($renderedPdfs);
                        $mergeNs = hrtime(true) - $mergeStartNs;
                        $chunkPageCount = PdfPageCounter::count($chunkBytes);
                    }
                }
            }
        }
        $renderNs = max(0, (hrtime(true) - $renderStartNs) - $mergeNs);

        $chunkFile = null;
        if ($chunkBytes !== null) {
            $storeStartNs = hrtime(true);
            $chunkFile = $pdfStorage->storePdfBytes(
                pdfBytes: $chunkBytes,
                originalName: sprintf('%s-batch-%d-chunk-%04d.pdf', $type->key(), $this->bulkOperationId, $this->chunkIndex + 1),
                attachable: $operation,
                collection: 'chunk_pdf',
                userId: $this->actorId,
            );
            $mergeNs += hrtime(true) - $storeStartNs;
        }
        $totalChunkNs = hrtime(true) - $chunkStartNs;

        $totalInChunk = count($this->subjects);
        $failedCount = count($failedSubjects);
        $chunkIndex = $this->chunkIndex;
        $operationId = $this->bulkOperationId;

        $timings = [
            'provide_ms' => round($provideNs / 1_000_000.0, 2),
            'compose_ms' => round($composeNs / 1_000_000.0, 2),
            'render_ms' => round($renderNs / 1_000_000.0, 2),
            'merge_ms' => round($mergeNs / 1_000_000.0, 2),
            'duration_ms' => round($totalChunkNs / 1_000_000.0, 2),
        ];

        DB::transaction(static function () use (
            $operationId,
            $chunkIndex,
            $chunkFile,
            $renderedCount,
            $failedCount,
            $totalInChunk,
            $failedSubjects,
            $timings,
            $usedPerDocumentFallback,
            $chunkPageCount,
        ): void {
            /** @var BulkOperation $locked */
            $locked = BulkOperation::query()
                ->whereKey($operationId)
                ->lockForUpdate()
                ->firstOrFail();

            $summary = is_array($locked->summary) ? $locked->summary : [];
            /** @var array<int|string, array<string, mixed>> $chunks */
            $chunks = is_array($summary['chunks'] ?? null) ? $summary['chunks'] : [];
            /** @var list<array<string, mixed>> $existingFailures */
            $existingFailures = is_array($summary['failed_subjects'] ?? null) ? $summary['failed_subjects'] : [];

            $chunks[$chunkIndex] = array_merge([
                'chunk_index' => $chunkIndex,
                'stored_file_id' => $chunkFile?->id,
                'stored_file_uuid' => $chunkFile?->uuid,
                'rendered_count' => $renderedCount,
                'failed_count' => $failedCount,
                'page_count' => $chunkPageCount,
                'used_per_document_fallback' => $usedPerDocumentFallback,
            ], $timings);

            $summary['chunks'] = $chunks;
            $summary['failed_subjects'] = array_merge($existingFailures, $failedSubjects);

            $locked->processed_items += $totalInChunk;
            $locked->failed_items += $failedCount;
            $locked->summary = $summary;
            $locked->save();
        });
    }

    public function failed(Throwable $exception): void
    {
        $organizationId = $this->tenantOrganizationId;
        if ($organizationId === null || $organizationId <= 0) {
            return;
        }

        $previous = Tenancy::current()->snapshot();
        Tenancy::actAs($organizationId);

        try {
            $subjects = $this->subjects;
            $chunkIndex = $this->chunkIndex;
            $operationId = $this->bulkOperationId;
            $errorMessage = mb_substr($exception->getMessage(), 0, 240);

            DB::transaction(function () use ($operationId, $chunkIndex, $subjects, $errorMessage): void {
                /** @var BulkOperation|null $locked */
                $locked = BulkOperation::query()
                    ->whereKey($operationId)
                    ->lockForUpdate()
                    ->first();

                if ($locked === null) {
                    return;
                }

                $summary = is_array($locked->summary) ? $locked->summary : [];
                /** @var array<int|string, array<string, mixed>> $chunks */
                $chunks = is_array($summary['chunks'] ?? null) ? $summary['chunks'] : [];
                if (isset($chunks[$chunkIndex])) {
                    return;
                }

                /** @var list<array<string, mixed>> $existingFailures */
                $existingFailures = is_array($summary['failed_subjects'] ?? null) ? $summary['failed_subjects'] : [];

                foreach ($subjects as $idx => $entry) {
                    $existingFailures[] = [
                        'subject' => $this->subjectLabel($entry, $idx),
                        'chunk_index' => $chunkIndex,
                        'error' => $errorMessage,
                    ];
                }

                $chunks[$chunkIndex] = [
                    'chunk_index' => $chunkIndex,
                    'stored_file_id' => null,
                    'stored_file_uuid' => null,
                    'rendered_count' => 0,
                    'failed_count' => count($subjects),
                ];

                $summary['chunks'] = $chunks;
                $summary['failed_subjects'] = $existingFailures;

                $locked->processed_items += count($subjects);
                $locked->failed_items += count($subjects);
                $locked->summary = $summary;
                $locked->save();
            });
        } finally {
            Tenancy::current()->restore($previous);
            Tenancy::syncLaravelContext(Tenancy::current());
        }
    }

    /**
     * Render items individually (concurrently when supported, retrying per item on failure)
     * so multi-page documents retain Chromium running "Page x of y" footers and failing subjects are listed.
     *
     * @param  list<array{index: int, label: string, composed: ComposedDocument}>  $preparedItems
     * @param  list<array{subject: string, chunk_index: int, error: string}>  $failedSubjects
     * @return list<string>
     */
    private function renderPerDocument(
        PdfRenderer $pdfRenderer,
        array $preparedItems,
        array &$failedSubjects,
    ): array {
        $renderedPdfs = [];
        $concurrency = max(1, (int) config('document.batch_concurrency', 4));

        if ($pdfRenderer instanceof ConcurrentPdfRenderer) {
            $renderInput = array_map(
                static fn (array $item): array => [
                    'html' => $item['composed']->html,
                    'options' => $item['composed']->pdfOptions,
                ],
                $preparedItems,
            );

            try {
                $results = $pdfRenderer->renderManyConcurrent($renderInput, $concurrency);
                foreach ($results as $result) {
                    $renderedPdfs[] = $result['pdf'];
                }

                return $renderedPdfs;
            } catch (Throwable) {
                // Retry individually so a single bad document does not fail the entire chunk.
            }
        }

        foreach ($preparedItems as $item) {
            try {
                $renderedPdfs[] = $pdfRenderer->render($item['composed']->html, $item['composed']->pdfOptions);
            } catch (Throwable $e) {
                $this->logSubjectFailure($item['label'], $e);
                $failedSubjects[] = [
                    'subject' => $item['label'],
                    'chunk_index' => $this->chunkIndex,
                    'error' => mb_substr($e->getMessage(), 0, 240),
                ];
            }
        }

        return $renderedPdfs;
    }

    private function logSubjectFailure(string $subjectLabel, Throwable $e): void
    {
        Log::warning('Document batch subject render failed', [
            'bulk_operation_id' => $this->bulkOperationId,
            'document_type' => $this->documentTypeKey,
            'chunk_index' => $this->chunkIndex,
            'subject' => $subjectLabel,
            'error' => $e->getMessage(),
        ]);
    }

    /**
     * @param  array{label?: string, key?: string|int, subject?: mixed}  $entry
     */
    private function subjectLabel(array $entry, int $fallbackIndex): string
    {
        if (isset($entry['label']) && $entry['label'] !== '') {
            return $entry['label'];
        }

        if (isset($entry['key'])) {
            return (string) $entry['key'];
        }

        $raw = $entry['subject'] ?? null;
        if (is_array($raw)) {
            foreach (['label', 'name', 'holder_name', 'id', 'uuid'] as $field) {
                if (isset($raw[$field]) && is_scalar($raw[$field]) && (string) $raw[$field] !== '') {
                    return (string) $raw[$field];
                }
            }
        }

        return sprintf('chunk-%d-item-%d', $this->chunkIndex + 1, $fallbackIndex + 1);
    }
}
