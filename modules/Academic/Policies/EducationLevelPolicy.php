<?php

declare(strict_types=1);

namespace Modules\Academic\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Academic\Models\EducationLevel;
use Modules\Core\Support\Authorization\BasePolicy;

final class EducationLevelPolicy extends BasePolicy
{
    public function viewAny(Authenticatable $user): bool
    {
        return $this->allows($user, 'academic.education_level.view');
    }

    public function view(Authenticatable $user, EducationLevel $level): bool
    {
        return $this->allows($user, 'academic.education_level.view', $level);
    }

    public function create(Authenticatable $user): bool
    {
        return $this->allows($user, 'academic.education_level.create');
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
