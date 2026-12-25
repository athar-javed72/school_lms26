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
use Modules\Document\Events\DocumentReissued;
use Modules\Document\Models\IssuedDocument;
use Modules\Document\Services\DocumentComposer;
use Modules\Document\Services\DocumentPdfStorage;
use Modules\Document\Services\DocumentTypeRegistry;
use Modules\Document\Services\VerificationCodeGenerator;
use Modules\Identity\Models\User;
use Throwable;

final class ReissueDocument
{
    private const MIN_REASON_LENGTH = 10;

    public function __construct(
        private readonly DocumentTypeRegistry $typeRegistry,
        private readonly DocumentComposer $composer,
        private readonly PdfRenderer $pdfRenderer,
        private readonly NumberingService $numberingService,
        private readonly VerificationCodeGenerator $codeGenerator,
        private readonly DocumentPdfStorage $pdfStorage,
        private readonly AuditRecorder $audit,
    ) {}

    /**
     * Reissue an existing issued document strictly from its frozen content_snapshot (BR-DOC-01).
     * Creates a new serial and verification code; marks the old document superseded with reason.
     */
    public function execute(IssuedDocument $existing, User $actor, string $reason): IssuedDocument
    {
        $trimmedReason = trim($reason);
        if (mb_strlen($trimmedReason) < self::MIN_REASON_LENGTH) {
            throw new DomainRuleViolation(
                errorCode: 'document.reason_too_short',
                translationKey: 'document::errors.reason_too_short',
                context: ['min' => self::MIN_REASON_LENGTH],
            );
        }

        $organizationId = Tenancy::current()->requireOrganization();
        $storedFileToCleanup = null;

        try {
            return DB::transaction(function () use (
                $existing,
                $actor,
                $trimmedReason,
                $organizationId,
                &$storedFileToCleanup,
            ): IssuedDocument {
                /** @var IssuedDocument $locked */
                $locked = IssuedDocument::query()
                    ->whereKey($existing->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($locked->status !== IssuedDocumentStatus::Issued) {
                    throw new DomainRuleViolation(
                        errorCode: 'document.not_reissuable',
                        translationKey: 'document::errors.not_reissuable',
                        context: ['status' => $locked->status->value],
                    );
                }

                $type = $this->typeRegistry->get($locked->document_type);
                $sequenceKey = $type->numberingSequenceKey();
                if (! is_string($sequenceKey) || $sequenceKey === '') {
                    throw new DomainRuleViolation(
                        errorCode: 'document.missing_sequence_key',
                        translationKey: 'document::errors.missing_sequence_key',
                        context: ['type' => $type->key()],
                    );
                }

                $snapshot = $locked->content_snapshot;
                $frozenData = DocumentData::fromSnapshot($snapshot);
                $issuedAt = now('UTC')->toImmutable();

                $newSerial = $this->numberingService->next(
                    sequenceKey: $sequenceKey,
                    scope: ScopeRef::branch($locked->branch_id),
                    date: $issuedAt,
                );
                $newCode = $this->codeGenerator->generateUnique();

                $localeMode = isset($snapshot['locale_mode']) && is_string($snapshot['locale_mode'])
                    ? DocumentLocaleMode::tryFrom($snapshot['locale_mode'])
                    : null;
                /** @var array<string, mixed> $snapshotOptions */
                $snapshotOptions = is_array($snapshot['template_options'] ?? null) ? $snapshot['template_options'] : [];

                $composed = $this->composer->compose(
                    documentTypeKey: $locked->document_type,
                    data: $frozenData,
                    template: $locked->template,
                    localeMode: $localeMode,
                    serialNo: $newSerial,
                    verificationCode: $newCode,
                    printedByName: $actor->name,
                    printedAtUtc: $issuedAt,
                    institutionId: $frozenData->institutionId,
                    branchId: $locked->branch_id,
                    options: $snapshotOptions,
                );

                $pdfBytes = $this->pdfRenderer->render($composed->html, $composed->pdfOptions);

                $newSnapshot = array_merge($snapshot, [
                    'serial_no' => $newSerial,
                    'verification_code' => $newCode,
                    'issued_at' => $issuedAt->toIso8601String(),
                    'issued_by_name' => $actor->name,
                    'reissued_from_uuid' => $locked->uuid,
                ]);

                $storedFile = $this->pdfStorage->storePdfBytes(
                    pdfBytes: $pdfBytes,
                    originalName: "{$type->key()}-{$newSerial}.pdf",
                    userId: (int) $actor->getAuthIdentifier(),
                );
                $storedFileToCleanup = $storedFile;

                /** @var IssuedDocument $replacement */
                $replacement = new IssuedDocument;
                $replacement->fill([
                    'document_type' => $locked->document_type,
                    'document_template_id' => $locked->document_template_id,
                    'template_version' => $locked->template_version,
                    'serial_no' => $newSerial,
                    'verification_code' => $newCode,
                    'subject_type' => $locked->subject_type,
                    'subject_id' => $locked->subject_id,
                    'content_snapshot' => $newSnapshot,
                    'stored_file_id' => $storedFile->id,
                    'issued_by' => (int) $actor->getAuthIdentifier(),
                    'issued_at' => $issuedAt,
                    'reprint_count' => 0,
                    'status' => IssuedDocumentStatus::Issued,
                    'created_by' => (int) $actor->getAuthIdentifier(),
                    'updated_by' => (int) $actor->getAuthIdentifier(),
                ]);
                $replacement->setAttribute('branch_id', $locked->branch_id);
                $replacement->save();

                $this->pdfStorage->attach(
                    storedFile: $storedFile,
                    attachable: $replacement,
                    collection: 'generated_pdf',
                    userId: (int) $actor->getAuthIdentifier(),
                );

                $oldStatus = $locked->status->value;
                $oldReprintCount = $locked->reprint_count;

                $locked->status = IssuedDocumentStatus::Superseded;
                $locked->superseded_by_id = $replacement->id;
                $locked->reprint_count = $oldReprintCount + 1;
                $locked->updated_by = (int) $actor->getAuthIdentifier();
                $locked->save();

                $this->audit->record(new AuditEntry(
                    action: 'document.issued.reissued',
                    module: 'document',
                    auditableType: 'issued_document',
                    auditableId: $locked->id,
                    auditableUuid: $locked->uuid,
                    oldValues: [
                        'status' => $oldStatus,
                        'serial_no' => $locked->serial_no,
                        'reprint_count' => $oldReprintCount,
                    ],
                    newValues: [
                        'status' => IssuedDocumentStatus::Superseded->value,
                        'superseded_by_uuid' => $replacement->uuid,
                        'new_serial_no' => $replacement->serial_no,
                        'reprint_count' => $locked->reprint_count,
                    ],
                    reason: $trimmedReason,
                ));

                event(new DocumentReissued(
                    organizationId: $organizationId,
                    branchId: $locked->branch_id,
                    oldDocumentId: $locked->id,
                    oldDocumentUuid: $locked->uuid,
                    newDocumentId: $replacement->id,
                    newDocumentUuid: $replacement->uuid,
                    documentType: $locked->document_type,
                    newSerialNo: $replacement->serial_no,
                    actorId: (int) $actor->getAuthIdentifier(),
                    reason: $trimmedReason,
                ));

                return $replacement;
            });
        } catch (Throwable $e) {
            if ($storedFileToCleanup !== null) {
                try {
                    $this->pdfStorage->deleteStoredFile($storedFileToCleanup);
                } catch (Throwable $cleanupException) {
                    Log::warning('Failed to clean up reissued PDF after rollback.', [
                        'error' => $cleanupException->getMessage(),
                    ]);
                }
            }

            throw $e;
        }
    }
}
