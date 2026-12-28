<?php

declare(strict_types=1);

namespace Modules\Document\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Models\StoredFile;
use Modules\Document\Contracts\PdfRenderer;
use Modules\Document\Enums\DocumentLocaleMode;
use Modules\Document\Models\DocumentTemplate;
use Modules\Document\Models\IssuedDocument;
use Modules\Document\Services\DocumentComposer;
use Modules\Document\Services\DocumentPdfStorage;
use Modules\Document\Services\DocumentTypeRegistry;
use Modules\Identity\Models\User;

final class RenderDocument
{
    public function __construct(
        private readonly DocumentTypeRegistry $typeRegistry,
        private readonly DocumentComposer $composer,
        private readonly PdfRenderer $pdfRenderer,
        private readonly DocumentPdfStorage $pdfStorage,
        private readonly AuditRecorder $audit,
    ) {}

    /**
     * Render a printable document without creating an issued_documents row.
     * Optionally persists the PDF as a stored_files row (DEC-215 pre-rendered storage).
     *
     * @param  array<string, mixed>  $options
     * @return array{bytes: string, stored_file: StoredFile|null}
     */
    public function execute(
        string $documentTypeKey,
        mixed $subject,
        ?DocumentTemplate $template = null,
        ?DocumentLocaleMode $localeMode = null,
        ?int $institutionId = null,
        ?int $branchId = null,
        bool $store = false,
        ?string $filename = null,
        ?User $actor = null,
        array $options = [],
    ): array {
        $type = $this->typeRegistry->get($documentTypeKey);
        if ($type->issuable()) {
            throw new DomainRuleViolation(
                errorCode: 'document.type_is_issuable',
                translationKey: 'document::errors.type_is_issuable',
                context: ['type' => $documentTypeKey],
            );
        }

        $provider = $this->typeRegistry->resolveProvider($type);
        $data = $provider->provide($subject, $options);

        $composed = $this->composer->compose(
            documentTypeKey: $type->key(),
            data: $data,
            template: $template,
            localeMode: $localeMode,
            printedByName: $actor?->name,
            institutionId: $institutionId ?? $data->institutionId,
            branchId: $branchId ?? $data->branchId,
            options: $options,
        );

        $pdfBytes = $this->pdfRenderer->render($composed->html, $composed->pdfOptions);

        $storedFile = null;
        if ($store) {
            $storedFile = $this->pdfStorage->storePdfBytes(
                pdfBytes: $pdfBytes,
                originalName: $filename ?? "{$type->key()}-".now('UTC')->format('YmdHis').'.pdf',
                userId: $actor !== null ? (int) $actor->getAuthIdentifier() : null,
            );
        }

        return [
            'bytes' => $pdfBytes,
            'stored_file' => $storedFile,
        ];
    }

    /**
     * Render a template preview PDF using the document type's sample() data.
     */
    public function previewSample(
        string $documentTypeKey,
        ?DocumentTemplate $template = null,
        ?DocumentLocaleMode $localeMode = null,
    ): string {
        $type = $this->typeRegistry->get($documentTypeKey);
        $composed = $this->composer->composeSample($type, $template, $localeMode);

        return $this->pdfRenderer->render($composed->html, $composed->pdfOptions);
    }

    /**
     * Reprint an issued document strictly from its immutable snapshot/stored PDF (BR-DOC-01).
     */
    public function reprint(IssuedDocument $document, User $actor): string
    {
        $bytes = DB::transaction(function () use ($document, $actor): string {
            /** @var IssuedDocument $locked */
            $locked = IssuedDocument::query()
                ->whereKey($document->id)
                ->lockForUpdate()
                ->firstOrFail();

            $storedFile = $locked->storedFile;
            $pdfBytes = $storedFile !== null
                ? $this->pdfStorage->readBytes($storedFile)
                : $this->rerenderFromSnapshot($locked);

            $oldCount = $locked->reprint_count;
            $locked->reprint_count = $oldCount + 1;
            $locked->updated_by = (int) $actor->getAuthIdentifier();
            $locked->save();

            $this->audit->record(new AuditEntry(
                action: 'document.issued.reprinted',
                module: 'document',
                auditableType: 'issued_document',
                auditableId: $locked->id,
                auditableUuid: $locked->uuid,
                oldValues: ['reprint_count' => $oldCount],
                newValues: ['reprint_count' => $locked->reprint_count],
            ));

            return $pdfBytes;
        });

        return $bytes;
    }

    private function rerenderFromSnapshot(IssuedDocument $document): string
    {
        $composed = $this->composer->composeFromIssued($document);

        return $this->pdfRenderer->render($composed->html, $composed->pdfOptions);
    }
}
