<?php

declare(strict_types=1);

namespace Modules\ImportExport\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Identity\Models\User;
use Modules\ImportExport\Models\ImportMapping;

final class UpdateImportMapping
{
    public function __construct(
        private readonly AuditRecorder $auditRecorder,
    ) {}

    public function execute(User $actor, ImportMapping $mapping, string $name): ImportMapping
    {
        return DB::transaction(function () use ($actor, $mapping, $name): ImportMapping {
            $oldName = $mapping->name;
            $mapping->name = trim($name);
            $mapping->updated_by = (int) $actor->id;
            $mapping->save();

            $this->auditRecorder->record(new AuditEntry(
                action: 'import_export.mapping.updated',
                module: 'import_export',
                auditableType: 'import_mapping',
                auditableId: (int) $mapping->id,
                auditableUuid: $mapping->uuid,
                oldValues: ['name' => $oldName],
                newValues: ['name' => $mapping->name],
                metadata: ['organization_id' => (int) $mapping->organization_id],
            ));

            return $mapping;
        });
    }
}
