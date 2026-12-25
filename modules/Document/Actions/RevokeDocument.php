<?php

declare(strict_types=1);

namespace Modules\Document\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;
use Modules\Document\Enums\IssuedDocumentStatus;
use Modules\Document\Events\DocumentRevoked;
use Modules\Document\Models\IssuedDocument;
use Modules\Identity\Models\User;

final class RevokeDocument
{
    private const MIN_REASON_LENGTH = 10;

    public function __construct(
        private readonly AuditRecorder $audit,
    ) {}

    public function execute(IssuedDocument $document, User $actor, string $reason): IssuedDocument
    {
        $trimmedReason = mb_substr(trim($reason), 0, 255);
        if (mb_strlen($trimmedReason) < self::MIN_REASON_LENGTH) {
            throw new DomainRuleViolation(
                errorCode: 'document.reason_too_short',
                translationKey: 'document::errors.reason_too_short',
                context: ['min' => self::MIN_REASON_LENGTH],
            );
        }

        $organizationId = Tenancy::current()->requireOrganization();

        return DB::transaction(function () use ($document, $actor, $trimmedReason, $organizationId): IssuedDocument {
            /** @var IssuedDocument $locked */
            $locked = IssuedDocument::query()
                ->whereKey($document->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== IssuedDocumentStatus::Issued) {
                throw new DomainRuleViolation(
                    errorCode: 'document.not_revocable',
                    translationKey: 'document::errors.not_revocable',
                    context: ['status' => $locked->status->value],
                );
            }

            $oldStatus = $locked->status->value;
            $locked->status = IssuedDocumentStatus::Revoked;
            $locked->revoked_at = now('UTC')->toImmutable();
            $locked->revoked_reason = $trimmedReason;
            $locked->updated_by = (int) $actor->getAuthIdentifier();
            $locked->save();

            $this->audit->record(new AuditEntry(
                action: 'document.issued.revoked',
                module: 'document',
                auditableType: 'issued_document',
                auditableId: $locked->id,
                auditableUuid: $locked->uuid,
                oldValues: [
                    'status' => $oldStatus,
                    'serial_no' => $locked->serial_no,
                ],
                newValues: [
                    'status' => IssuedDocumentStatus::Revoked->value,
                    'revoked_at' => $locked->revoked_at->toIso8601String(),
                ],
                reason: $trimmedReason,
            ));

            event(new DocumentRevoked(
                organizationId: $organizationId,
                branchId: $locked->branch_id,
                issuedDocumentId: $locked->id,
                issuedDocumentUuid: $locked->uuid,
                documentType: $locked->document_type,
                serialNo: $locked->serial_no,
                actorId: (int) $actor->getAuthIdentifier(),
                reason: $trimmedReason,
            ));

            return $locked;
        });
    }
}
