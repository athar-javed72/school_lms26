<?php

declare(strict_types=1);

namespace Modules\Document\Actions;

use Illuminate\Bus\Batch;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Modules\Core\Enums\BulkOperationStatus;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Models\BulkOperation;
use Modules\Core\Tenancy\Tenancy;
use Modules\Document\Enums\DocumentLocaleMode;
use Modules\Document\Jobs\MergeBatchPdf;
use Modules\Document\Jobs\RenderDocumentChunk;
use Modules\Document\Models\DocumentTemplate;
use Modules\Document\Services\DocumentComposer;
use Modules\Document\Services\DocumentTemplateResolver;
use Modules\Document\Services\DocumentTypeRegistry;
use Modules\Identity\Models\User;

final class RenderDocumentBatch
{
    public const CONTEXT_CACHE_TTL_SECONDS = 3600;

    public function __construct(
        private readonly DocumentTypeRegistry $typeRegistry,
        private readonly DocumentTemplateResolver $templateResolver,
        private readonly DocumentComposer $composer,
    ) {}

    public static function contextCacheKey(int $organizationId, int $operationId): string
    {
        return "org:{$organizationId}:document:batch-ctx:{$operationId}:v1";
    }

    /**
     * Queue chunked batch rendering (50 subjects per chunk) on the `documents` queue
     * and merge all chunks into one pre-rendered PDF stored on the BulkOperation (DEC-215).
     *
     * @param  list<array{label?: string, key?: string|int, subject: mixed}>  $subjects
     * @param  array<string, mixed>  $options
     */
    public function execute(
        string $documentTypeKey,
        array $subjects,
        User $actor,
        ?string $batchScope = null,
        ?DocumentTemplate $template = null,
        ?DocumentLocaleMode $localeMode = null,
        ?int $institutionId = null,
        ?int $branchId = null,
        ?int $retentionMonths = null,
        array $options = [],
    ): BulkOperation {
        $context = Tenancy::current();
        $organizationId = $context->requireOrganization();
        $type = $this->typeRegistry->get($documentTypeKey);
        if ($type->issuable()) {
            throw new DomainRuleViolation(
                errorCode: 'document.type_is_issuable',
                translationKey: 'document::errors.type_is_issuable',
                context: ['type' => $documentTypeKey],
            );
        }

        $resolvedBranchId = $branchId ?? $context->activeBranchId;
        $resolvedTemplate = $template ?? $this->templateResolver->resolve($type, $institutionId);

        $chunkSize = max(1, (int) config('document.batch_chunk_size', 50));
        $chunks = $subjects === [] ? [] : array_chunk($subjects, $chunkSize);

        /** @var array<string, int> $retentionMap */
        $retentionMap = config('document.prerender_retention_months', []);
        $resolvedRetention = $retentionMonths
            ?? (int) ($retentionMap[$type->key()] ?? $retentionMap['default'] ?? 13);
        $retainUntil = now('UTC')->addMonths(max(1, $resolvedRetention))->toIso8601String();

        /** @var BulkOperation $operation */
        $operation = BulkOperation::query()->create([
            'operation_type' => 'document_batch_render',
            'user_id' => (int) $actor->getAuthIdentifier(),
            'branch_id' => $resolvedBranchId,
            'parameters' => [
                'document_type' => $type->key(),
                'batch_scope' => $batchScope,
                'template_uuid' => $resolvedTemplate?->uuid,
                'locale_mode' => $localeMode?->value,
                'chunk_size' => $chunkSize,
                'chunk_count' => count($chunks),
                'prerendered' => true,
                'retention_months' => $resolvedRetention,
                'retain_until' => $retainUntil,
            ],
            'status' => BulkOperationStatus::Running,
            'total_items' => count($subjects),
            'processed_items' => 0,
            'failed_items' => 0,
            'summary' => [
                'chunks' => [],
                'chunk_count' => count($chunks),
                'failed_subjects' => [],
                'prerendered' => true,
                'retention_months' => $resolvedRetention,
                'retain_until' => $retainUntil,
            ],
            'started_at' => now('UTC')->toImmutable(),
            'created_by' => (int) $actor->getAuthIdentifier(),
            'updated_by' => (int) $actor->getAuthIdentifier(),
        ]);

        if ($chunks === []) {
            $operation->status = BulkOperationStatus::Completed;
            $operation->finished_at = now('UTC')->toImmutable();
            $operation->save();

            return $operation;
        }

        $renderContext = $this->composer->prepareContext(
            documentTypeKey: $type->key(),
            template: $resolvedTemplate,
            localeMode: $localeMode,
            printedByName: $actor->name,
            institutionId: $institutionId,
            branchId: $resolvedBranchId,
            options: $options,
        );
        Cache::put(
            self::contextCacheKey($organizationId, (int) $operation->id),
            $renderContext->toArray(),
            self::CONTEXT_CACHE_TTL_SECONDS,
        );

        $jobs = [];
        foreach ($chunks as $chunkIndex => $chunkSubjects) {
            $jobs[] = new RenderDocumentChunk(
                bulkOperationId: (int) $operation->id,
                documentTypeKey: $type->key(),
                chunkIndex: $chunkIndex,
                subjects: $chunkSubjects,
                templateId: $resolvedTemplate?->id,
                localeMode: $localeMode?->value,
                institutionId: $institutionId,
                branchId: $resolvedBranchId,
                actorId: (int) $actor->getAuthIdentifier(),
                options: $options,
            );
        }

        $operationId = (int) $operation->id;

        $batch = Bus::batch($jobs)
            ->name("document_batch:{$type->key()}:org:{$organizationId}:op:{$operationId}")
            ->onQueue('documents')
            ->allowFailures()
            ->finally(static function (Batch $batch) use ($organizationId, $operationId): void {
                $previous = Tenancy::current()->snapshot();
                Tenancy::actAs($organizationId);

                try {
                    MergeBatchPdf::dispatch($operationId);
                } finally {
                    Tenancy::current()->restore($previous);
                    Tenancy::syncLaravelContext(Tenancy::current());
                }
            })
            ->dispatch();

        $operation->refresh();
        $operation->job_batch_id = $batch->id;
        $operation->save();

        return $operation->fresh() ?? $operation;
    }
}
