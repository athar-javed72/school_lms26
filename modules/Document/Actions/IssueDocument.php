<?php

declare(strict_types=1);

namespace Modules\Document\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Data\ScopeRef;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Services\NumberingService;
use Modules\Core\Tenancy\Tenancy;
use Modules\Document\Contracts\PdfRenderer;
use Modules\Document\Data\DocumentData;
use Modules\Document\Enums\DocumentLocaleMode;
use Modules\Document\Enums\IssuedDocumentStatus;
use Modules\Document\Events\DocumentIssued;
use Modules\Document\Models\DocumentTemplate;
use Modules\Document\Models\IssuedDocument;
use Modules\Document\Services\DocumentComposer;
use Modules\Document\Services\DocumentPdfStorage;
use Modules\Document\Services\DocumentTemplateResolver;
use Modules\Document\Services\DocumentTypeRegistry;
use Modules\Document\Services\VerificationCodeGenerator;
use Modules\Identity\Models\User;
use Throwable;

final class IssueDocument
{
    public function __construct(
        private readonly DocumentTypeRegistry $typeRegistry,
        private readonly DocumentTemplateResolver $templateResolver,
        private readonly DocumentComposer $composer,
        private readonly PdfRenderer $pdfRenderer,
        private readonly NumberingService $numberingService,
        private readonly VerificationCodeGenerator $codeGenerator,
        private readonly DocumentPdfStorage $pdfStorage,
        private readonly AuditRecorder $audit,
    ) {}

    /**
     * Issue a registered document with serial number, global verification code,
     * immutable content snapshot (BR-DOC-01), stored PDF, event, and audit entry.
     *
     * @param  array<string, mixed>  $options
     */
    public function execute(
        string $documentTypeKey,
        mixed $subject,
        User $actor,
        ?int $branchId = null,
        ?int $institutionId = null,
        ?DocumentTemplate $template = null,
        ?DocumentLocaleMode $localeMode = null,
        array $options = [],
    ): IssuedDocument {
        $context = Tenancy::current();
        $organizationId = $context->requireOrganization();
        $resolvedBranchId = $branchId ?? $context->activeBranchId;

        if ($resolvedBranchId === null) {
            throw new DomainRuleViolation(
                errorCode: 'core.select_branch_first',
                translationKey: 'core::errors.select_branch_first',
            );
        }

        $type = $this->typeRegistry->get($documentTypeKey);
        if (! $type->issuable()) {
            throw new DomainRuleViolation(
                errorCode: 'document.type_not_issuable',
                translationKey: 'document::errors.type_not_issuable',
                context: ['type' => $documentTypeKey],
            );
        }

        $sequenceKey = $type->numberingSequenceKey();
        if (! is_string($sequenceKey) || $sequenceKey === '') {
            throw new DomainRuleViolation(
                errorCode: 'document.missing_sequence_key',
                translationKey: 'document::errors.missing_sequence_key',
                context: ['type' => $documentTypeKey],
            );
        }

        $provider = $this->typeRegistry->resolveProvider($type);
        $data = $provider->provide($subject, $options);
        $resolvedInstitutionId = $institutionId ?? $data->institutionId;
        $resolvedTemplate = $template ?? $this->templateResolver->resolve($type, $resolvedInstitutionId);

        if ($resolvedTemplate === null) {
            $resolvedTemplate = $this->createDefaultTemplate(
                documentTypeKey: $type->key(),
                defaultViewKey: $type->defaultViewKey(),
                paperSize: $type->paperPreset()->value,
                orientation: $type->orientation()->value,
                localeMode: ($localeMode ?? $type->supportedLocaleModes()[0])->value,
                institutionId: $resolvedInstitutionId,
                name: __($type->labelKey()),
                actorId: (int) $actor->getAuthIdentifier(),
                options: $this->templateResolver->normalizeOptions([], $type),
            );
        }

        [$subjectType, $subjectId] = $this->resolveSubjectIdentity($subject, $data);
        $storedFileToCleanup = null;

        try {
            $issuedDocument = DB::transaction(function () use (
                $organizationId,
                $resolvedBranchId,
                $resolvedInstitutionId,
                $type,
                $sequenceKey,
                $data,
                $resolvedTemplate,
                $localeMode,
                $subjectType,
                $subjectId,
                $actor,
                $options,
                &$storedFileToCleanup,
            ): IssuedDocument {
                $issuedAt = now('UTC')->toImmutable();
                $serialNo = $this->numberingService->next(
                    sequenceKey: $sequenceKey,
                    scope: ScopeRef::branch($resolvedBranchId),
                    date: $issuedAt,
                );
                $verificationCode = $this->codeGenerator->generateUnique();

                $composed = $this->composer->compose(
                    documentTypeKey: $type->key(),
                    data: $data,
                    template: $resolvedTemplate,
                    localeMode: $localeMode,
                    serialNo: $serialNo,
                    verificationCode: $verificationCode,
                    printedByName: $actor->name,
                    printedAtUtc: $issuedAt,
                    institutionId: $resolvedInstitutionId,
                    branchId: $resolvedBranchId,
                    options: $options,
                );

                $pdfBytes = $this->pdfRenderer->render($composed->html, $composed->pdfOptions);

                $snapshot = array_merge($data->toSnapshot(), [
                    'serial_no' => $serialNo,
                    'verification_code' => $verificationCode,
                    'issued_at' => $issuedAt->toIso8601String(),
                    'issued_by_name' => $actor->name,
                    'locale_mode' => $composed->localeMode->value,
                    'template_options' => $composed->options,
                ]);

                $storedFile = $this->pdfStorage->storePdfBytes(
                    pdfBytes: $pdfBytes,
                    originalName: "{$type->key()}-{$serialNo}.pdf",
                    userId: (int) $actor->getAuthIdentifier(),
                );
                $storedFileToCleanup = $storedFile;

                /** @var IssuedDocument $document */
                $document = new IssuedDocument;
                $document->fill([
                    'document_type' => $type->key(),
                    'document_template_id' => $resolvedTemplate->id,
                    'template_version' => $resolvedTemplate->version,
                    'serial_no' => $serialNo,
                    'verification_code' => $verificationCode,
                    'subject_type' => $subjectType,
                    'subject_id' => $subjectId,
                    'content_snapshot' => $snapshot,
                    'stored_file_id' => $storedFile->id,
                    'issued_by' => (int) $actor->getAuthIdentifier(),
                    'issued_at' => $issuedAt,
                    'reprint_count' => 0,
                    'status' => IssuedDocumentStatus::Issued,
                    'created_by' => (int) $actor->getAuthIdentifier(),
                    'updated_by' => (int) $actor->getAuthIdentifier(),
                ]);
                $document->setAttribute('branch_id', $resolvedBranchId);
                $document->save();

                $this->pdfStorage->attach(
                    storedFile: $storedFile,
                    attachable: $document,
                    collection: 'generated_pdf',
                    userId: (int) $actor->getAuthIdentifier(),
                );

                $this->audit->record(new AuditEntry(
                    action: 'document.issued.created',
                    module: 'document',
                    auditableType: 'issued_document',
                    auditableId: $document->id,
                    auditableUuid: $document->uuid,
                    newValues: [
                        'document_type' => $document->document_type,
                        'serial_no' => $document->serial_no,
                        'subject_type' => $document->subject_type,
                        'subject_id' => $document->subject_id,
                        'template_version' => $document->template_version,
                        'status' => $document->status->value,
                    ],
                ));

                event(new DocumentIssued(
                    organizationId: $organizationId,
                    branchId: $resolvedBranchId,
                    issuedDocumentId: $document->id,
                    issuedDocumentUuid: $document->uuid,
                    documentType: $document->document_type,
                    serialNo: $document->serial_no,
                    verificationCode: $document->verification_code,
                    subjectType: $document->subject_type,
                    subjectId: $document->subject_id,
                    issuedBy: $document->issued_by,
                ));

                return $document;
            });

            return $issuedDocument;
        } catch (Throwable $e) {
            if ($storedFileToCleanup !== null) {
                try {
                    $this->pdfStorage->deleteStoredFile($storedFileToCleanup);
                } catch (Throwable $cleanupException) {
                    Log::warning('Failed to clean up orphaned document PDF after rollback.', [
                        'error' => $cleanupException->getMessage(),
                    ]);
                }
            }

            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function createDefaultTemplate(
        string $documentTypeKey,
        string $defaultViewKey,
        string $paperSize,
        string $orientation,
        string $localeMode,
        ?int $institutionId,
        string $name,
        int $actorId,
        array $options,
    ): DocumentTemplate {
        /** @var DocumentTemplate $template */
        $template = DocumentTemplate::query()->create([
            'institution_id' => $institutionId,
            'document_type' => $documentTypeKey,
            'name' => mb_substr($name, 0, 150),
            'locale_mode' => $localeMode,
            'paper_size' => $paperSize,
            'orientation' => $orientation,
            'view_key' => $defaultViewKey,
            'options' => $options,
            'is_default' => true,
            'version' => 1,
            'created_by' => $actorId,
            'updated_by' => $actorId,
        ]);

        return $template;
    }

    /**
     * @return array{0: string, 1: int}
     */
    private function resolveSubjectIdentity(mixed $subject, DocumentData $data): array
    {
        if ($data->subjectType !== null && $data->subjectId !== null) {
            return [$data->subjectType, $data->subjectId];
        }

        if (is_object($subject) && method_exists($subject, 'getMorphClass') && method_exists($subject, 'getKey')) {
            $key = $subject->getKey();

            return [(string) $subject->getMorphClass(), is_numeric($key) ? (int) $key : 0];
        }

        return ['unknown', 0];
    }
}
