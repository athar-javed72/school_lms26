<?php

declare(strict_types=1);

namespace Modules\Organization\Actions;

use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Organization\Enums\InstitutionCurriculum;
use Modules\Organization\Enums\InstitutionType;
use Modules\Organization\Models\Institution;

final class CreateInstitution
{
    public function __construct(
        private readonly AuditRecorder $audit,
    ) {}

    public function execute(
        string $name,
        ?string $nameUr,
        InstitutionType $type,
        InstitutionCurriculum $curriculum,
        ?string $registrationNo,
        ?string $address,
        ?string $phone,
        ?string $email,
    ): Institution {
        $institution = Institution::query()->create([
            'name' => $name,
            'name_ur' => $nameUr,
            'type' => $type,
            'curriculum' => $curriculum,
            'registration_no' => $registrationNo,
            'address' => $address,
            'phone' => $phone,
            'email' => $email,
            'is_active' => true,
        ]);

        $this->audit->record(new AuditEntry(
            action: 'organization.institution.created',
            module: 'organization',
            auditableType: 'institution',
            auditableId: (int) $institution->id,
            auditableUuid: $institution->uuid,
            newValues: [
                'name' => $name,
                'type' => $type->value,
                'curriculum' => $curriculum->value,
            ],
        ));

        return $institution;
    }
}
