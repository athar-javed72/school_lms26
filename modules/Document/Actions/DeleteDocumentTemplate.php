<?php

declare(strict_types=1);

namespace Modules\Document\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Document\Models\DocumentTemplate;
use Modules\Identity\Models\User;

final class DeleteDocumentTemplate
{
    public function __construct(
        private readonly AuditRecorder $audit,
    ) {}

    public function execute(DocumentTemplate $template, User $actor): void
    {
        DB::transaction(function () use ($template, $actor): void {
            /** @var DocumentTemplate $locked */
            $locked = DocumentTemplate::query()
                ->whereKey($template->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->issuedDocuments()->exists()) {
                throw new DomainRuleViolation(
                    errorCode: 'document.template_in_use',
                    translationKey: 'document::errors.template_in_use',
                );
            }

            $oldValues = [
                'document_type' => $locked->document_type,
                'name' => $locked->name,
                'is_default' => $locked->is_default,
            ];

            $locked->deleted_by = (int) $actor->getAuthIdentifier();
            $locked->is_default = false;
            $locked->save();
            $locked->delete();

            $this->audit->record(new AuditEntry(
                action: 'document.template.deleted',
                module: 'document',
                auditableType: 'document_template',
                auditableId: $locked->id,
                auditableUuid: $locked->uuid,
                oldValues: $oldValues,
            ));
        });
    }
}
