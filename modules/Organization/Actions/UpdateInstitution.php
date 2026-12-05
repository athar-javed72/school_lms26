<?php

declare(strict_types=1);

namespace Modules\Organization\Actions;

use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Organization\Enums\InstitutionCurriculum;
use Modules\Organization\Enums\InstitutionType;
use Modules\Organization\Models\Institution;

final class UpdateInstitution
{
    public function __construct(
        private readonly AuditRecorder $audit,
    ) {}

    public function execute(
        Institution $institution,
        string $name,
        ?string $nameUr,
        InstitutionType $type,
        InstitutionCurriculum $curriculum,
        ?string $registrationNo,
    ): Institution {
        $before = [
            'name' => $institution->name,
            'type' => $institution->type->value,
            'curriculum' => $institution->curriculum->value,
        ];

        $institution->fill([
            'name' => $name,
            'name_ur' => $nameUr,
            'type' => $type,
            'curriculum' => $curriculum,
            'registration_no' => $registrationNo,
        ])->save();

        $this->audit->record(new AuditEntry(
            action: 'organization.institution.updated',
            module: 'organization',
            auditableType: 'institution',
            auditableId: (int) $institution->id,
            auditableUuid: $institution->uuid,
            oldValues: $before,
            newValues: [
                'name' => $name,
                'type' => $type->value,
                'curriculum' => $curriculum->value,
            ],
        ));

        return $institution;
    }
}
