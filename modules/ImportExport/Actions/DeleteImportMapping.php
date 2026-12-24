<?php

declare(strict_types=1);

namespace Modules\ImportExport\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Identity\Models\User;
use Modules\ImportExport\Models\ImportJob;
use Modules\ImportExport\Models\ImportMapping;

final class DeleteImportMapping
{
    public function __construct(
        private readonly AuditRecorder $auditRecorder,
    ) {}

    public function execute(User $actor, ImportMapping $mapping): void
    {
        DB::transaction(function () use ($actor, $mapping): void {
            $id = (int) $mapping->id;
            $uuid = $mapping->uuid;
            $orgId = (int) $mapping->organization_id;
            $name = $mapping->name;
            $type = $mapping->import_type;

            // Detach historical import jobs so FK RESTRICT allows removing the saved preset.
            ImportJob::query()
                ->where('import_mapping_id', $id)
                ->update(['import_mapping_id' => null]);

            $mapping->delete();

            $this->auditRecorder->record(new AuditEntry(
                action: 'import_export.mapping.deleted',
                module: 'import_export',
                auditableType: 'import_mapping',
                auditableId: $id,
                auditableUuid: $uuid,
                oldValues: ['name' => $name, 'import_type' => $type],
                metadata: [
                    'organization_id' => $orgId,
                    'user_id' => (int) $actor->id,
                ],
            ));
        });
    }
}
