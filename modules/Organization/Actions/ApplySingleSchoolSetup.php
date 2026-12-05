<?php

declare(strict_types=1);

namespace Modules\Organization\Actions;

use Modules\Organization\Enums\InstitutionCurriculum;
use Modules\Organization\Enums\InstitutionType;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Organization;
use Modules\Organization\Support\OnboardingStepRegistry;

final class ApplySingleSchoolSetup
{
    public function __construct(
        private readonly CreateInstitution $createInstitution,
        private readonly CreateBranch $createBranch,
        private readonly OnboardingStepRegistry $onboarding,
    ) {}

    public function execute(
        Organization $organization,
        int $userId,
        string $name,
        InstitutionType $type,
        InstitutionCurriculum $curriculum,
    ): Branch {
        $institution = $this->createInstitution->execute(
            name: $name,
            nameUr: $organization->display_name_ur,
            type: $type,
            curriculum: $curriculum,
            registrationNo: null,
            address: $organization->address,
            phone: $organization->phone,
            email: $organization->email,
        );

        $branch = $this->createBranch->execute(
            institution: $institution,
            code: 'MAIN',
            name: $name,
            nameUr: $organization->display_name_ur,
            address: $organization->address,
            city: $organization->city,
            phone: $organization->phone,
            wings: ['combined'],
        );

        $this->onboarding->complete('institutions', $userId);
        $this->onboarding->complete('branches', $userId);

        return $branch;
    }
}
