<?php

declare(strict_types=1);

namespace Modules\Document\Jobs;

use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Core\Concerns\DispatchesWithTenant;
use Modules\Core\Models\BulkOperation;
use Modules\Core\Tenancy\Tenancy;
use Modules\Document\Contracts\PdfRenderer;
use Modules\Document\Enums\DocumentLocaleMode;
use Modules\Document\Models\DocumentTemplate;
use Modules\Document\Services\DocumentComposer;
use Modules\Document\Services\DocumentPdfStorage;
use Modules\Document\Services\DocumentTypeRegistry;
use Modules\Identity\Models\User;
use Throwable;

/**
 * Renders one chunk (default 50 subjects) on the `documents` queue, merges the chunk
 * PDFs into a single stored chunk PDF, and records progress + failed subjects on BulkOperation.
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

        $type = $typeRegistry->get($this->documentTypeKey);
        $provider = $typeRegistry->resolveProvider($type);
        $template = $this->templateId !== null ? DocumentTemplate::query()->find($this->templateId) : null;
        $localeMode = $this->localeMode !== null ? DocumentLocaleMode::tryFrom($this->localeMode) : null;
        $actorName = $this->actorId !== null
            ? User::query()->whereKey($this->actorId)->value('name')
            : null;
        $printedBy = is_string($actorName) && $actorName !== '' ? $actorName : null;

        /** @var list<string> $renderedPdfs */
        $renderedPdfs = [];
        /** @var list<array{subject: string, chunk_index: int, error: string}> $failedSubjects */
        $failedSubjects = [];

        foreach ($this->subjects as $itemIndex => $entry) {
            $subjectLabel = $this->subjectLabel($entry, $itemIndex);
            $subjectPayload = $entry['subject'] ?? $entry;

            try {
                $data = $provider->provide($subjectPayload, $this->options);
                $composed = $composer->compose(
                    documentTypeKey: $type->key(),
                    data: $data,
                    template: $template,
                    localeMode: $localeMode,
                    printedByName: $printedBy,
                    institutionId: $this->institutionId ?? $data->institutionId,
                    branchId: $this->branchId ?? $data->branchId,
                    options: $this->options,
                );

                $renderedPdfs[] = $pdfRenderer->render($composed->html, $composed->pdfOptions);
            } catch (Throwable $e) {
                Log::warning('Document batch subject render failed', [
                    'bulk_operation_id' => $this->bulkOperationId,
                    'document_type' => $this->documentTypeKey,
                    'chunk_index' => $this->chunkIndex,
                    'subject' => $subjectLabel,
                    'error' => $e->getMessage(),
                ]);

                $failedSubjects[] = [
                    'subject' => $subjectLabel,
                    'chunk_index' => $this->chunkIndex,
                    'error' => mb_substr($e->getMessage(), 0, 240),
                ];
            }
        }

        $chunkFile = null;
        if ($renderedPdfs !== []) {
            $chunkBytes = count($renderedPdfs) === 1
                ? $renderedPdfs[0]
                : $pdfRenderer->merge($renderedPdfs);

            $chunkFile = $pdfStorage->storePdfBytes(
                pdfBytes: $chunkBytes,
                originalName: sprintf('%s-batch-%d-chunk-%04d.pdf', $type->key(), $this->bulkOperationId, $this->chunkIndex + 1),
                attachable: $operation,
                collection: 'chunk_pdf',
                userId: $this->actorId,
            );
        }

        $totalInChunk = count($this->subjects);
        $renderedCount = count($renderedPdfs);
        $failedCount = count($failedSubjects);
        $chunkIndex = $this->chunkIndex;
        $operationId = $this->bulkOperationId;

        DB::transaction(static function () use (
            $operationId,
            $chunkIndex,
            $chunkFile,
            $renderedCount,
            $failedCount,
            $totalInChunk,
            $failedSubjects,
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

            $chunks[$chunkIndex] = [
                'chunk_index' => $chunkIndex,
                'stored_file_id' => $chunkFile?->id,
                'stored_file_uuid' => $chunkFile?->uuid,
                'rendered_count' => $renderedCount,
                'failed_count' => $failedCount,
            ];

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
