<?php

declare(strict_types=1);

namespace Modules\Organization\Actions;

use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Organization\Models\Department;

final class SaveDepartment
{
    public function __construct(
        private readonly AuditRecorder $audit,
    ) {}

    public function execute(?Department $department, ?int $branchId, string $name, ?string $nameUr, ?string $code): Department
    {
        $creating = $department === null;
        $department ??= new Department;
        $department->fill([
            'branch_id' => $branchId,
            'name' => $name,
            'name_ur' => $nameUr,
            'code' => $code,
        ])->save();

        $this->audit->record(new AuditEntry(
            action: $creating ? 'organization.department.created' : 'organization.department.updated',
            module: 'organization',
            auditableType: 'department',
            auditableId: (int) $department->id,
            auditableUuid: $department->uuid,
            newValues: ['name' => $name, 'code' => $code, 'branch_id' => $branchId],
        ));

        return $department;
    }
}
