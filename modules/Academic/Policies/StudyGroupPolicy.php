<?php

declare(strict_types=1);

namespace Modules\Academic\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Academic\Models\StudyGroup;
use Modules\Core\Support\Authorization\BasePolicy;
use Modules\Organization\Models\Institution;

final class StudyGroupPolicy extends BasePolicy
{
    public function viewAny(Authenticatable $user): bool
    {
        return $this->institutionScope()->hasAnyGrant($user, 'academic.study_group.view');
    }

    public function view(Authenticatable $user, StudyGroup $group): bool
    {
        return $this->allows($user, 'academic.study_group.view', $group);
    }

    public function create(Authenticatable $user, ?Institution $institution = null): bool
    {
        if ($institution instanceof Institution) {
            return $this->recordMatchesOrganization($user, $institution)
                && $this->institutionScope()->allowsInstitution($user, 'academic.study_group.create', (int) $institution->id);
        }

        return $this->institutionScope()->hasAnyGrant($user, 'academic.study_group.create');
    }

    public function update(Authenticatable $user, StudyGroup $group): bool
    {
        return $this->allows($user, 'academic.study_group.update', $group);
    }

    public function delete(Authenticatable $user, StudyGroup $group): bool
    {
        return $this->allows($user, 'academic.study_group.delete', $group);
    }
}
