<?php

declare(strict_types=1);

namespace Modules\Organization\Services;

use Modules\Organization\Actions\UpdateInstitution;
use Modules\Organization\Contracts\InstitutionCurriculumUpdater;
use Modules\Organization\Enums\InstitutionCurriculum;
use Modules\Organization\Models\Institution;

final class InstitutionCurriculumUpdaterService implements InstitutionCurriculumUpdater
{
    public function __construct(
        private readonly UpdateInstitution $updateInstitution,
    ) {}

    public function updateCurriculum(Institution $institution, InstitutionCurriculum $curriculum): Institution
    {
        if ($institution->curriculum === $curriculum) {
            return $institution;
        }

        return $this->updateInstitution->execute(
            institution: $institution,
            name: $institution->name,
            nameUr: $institution->name_ur,
            type: $institution->type,
            curriculum: $curriculum,
            registrationNo: $institution->registration_no,
        );
    }
}
