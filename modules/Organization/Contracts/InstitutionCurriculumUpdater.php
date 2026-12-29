<?php

declare(strict_types=1);

namespace Modules\Organization\Contracts;

use Modules\Organization\Enums\InstitutionCurriculum;
use Modules\Organization\Models\Institution;

interface InstitutionCurriculumUpdater
{
    public function updateCurriculum(Institution $institution, InstitutionCurriculum $curriculum): Institution;
}
