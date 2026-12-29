<?php

declare(strict_types=1);

namespace Modules\Academic\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Academic\Models\EducationLevel;
use Modules\Core\Support\Authorization\BasePolicy;
use Modules\Organization\Models\Institution;

final class EducationLevelPolicy extends BasePolicy
{
    public function viewAny(Authenticatable $user): bool
    {
        return $this->institutionScope()->hasAnyGrant($user, 'academic.education_level.view');
    }

    public function view(Authenticatable $user, EducationLevel $level): bool
    {
        return $this->allows($user, 'academic.education_level.view', $level);
    }

    public function create(Authenticatable $user, ?Institution $institution = null): bool
    {
        if ($institution instanceof Institution) {
            return $this->recordMatchesOrganization($user, $institution)
                && $this->institutionScope()->allowsInstitution($user, 'academic.education_level.create', (int) $institution->id);
        }

        return $this->institutionScope()->hasAnyGrant($user, 'academic.education_level.create');
    }

    public function update(Authenticatable $user, EducationLevel $level): bool
    {
        return $this->allows($user, 'academic.education_level.update', $level);
    }

    public function delete(Authenticatable $user, EducationLevel $level): bool
    {
        return $this->allows($user, 'academic.education_level.delete', $level);
    }
}
