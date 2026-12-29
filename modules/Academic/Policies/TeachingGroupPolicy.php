<?php

declare(strict_types=1);

namespace Modules\Academic\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Academic\Models\AcademicClass;
use Modules\Academic\Models\TeachingGroup;
use Modules\Core\Support\Authorization\BasePolicy;

final class TeachingGroupPolicy extends BasePolicy
{
    public function viewAny(Authenticatable $user): bool
    {
        return $this->permissions->can($user, 'academic.teaching_group.view', $this->tenantContext->activeBranchId)
            || ($this->tenantContext->activeBranchId === null && $this->hasAnyAllowedBranchPermission($user, 'academic.teaching_group.view'));
    }

    public function view(Authenticatable $user, TeachingGroup|AcademicClass $record): bool
    {
        return $this->allows($user, 'academic.teaching_group.view', $record);
    }

    public function create(Authenticatable $user, ?AcademicClass $academicClass = null): bool
    {
        if ($academicClass instanceof AcademicClass) {
            return $this->allows($user, 'academic.teaching_group.create', $academicClass);
        }

        if ($this->tenantContext->activeBranchId === null) {
            return false;
        }

        return $this->permissions->can($user, 'academic.teaching_group.create', $this->tenantContext->activeBranchId);
    }

    public function update(Authenticatable $user, TeachingGroup $teachingGroup): bool
    {
        return $this->allows($user, 'academic.teaching_group.update', $teachingGroup);
    }

    public function delete(Authenticatable $user, TeachingGroup $teachingGroup): bool
    {
        return $this->allows($user, 'academic.teaching_group.delete', $teachingGroup);
    }

    public function assign(Authenticatable $user, TeachingGroup $teachingGroup): bool
    {
        return $this->allows($user, 'academic.teaching_group.assign', $teachingGroup);
    }

    private function hasAnyAllowedBranchPermission(Authenticatable $user, string $key): bool
    {
        foreach ($this->tenantContext->allowedBranchIds as $branchId) {
            if ($this->permissions->can($user, $key, $branchId)) {
                return true;
            }
        }

        return false;
    }
}
