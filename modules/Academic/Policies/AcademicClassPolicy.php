<?php

declare(strict_types=1);

namespace Modules\Academic\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Academic\Models\AcademicClass;
use Modules\Core\Support\Authorization\BasePolicy;

final class AcademicClassPolicy extends BasePolicy
{
    public function viewAny(Authenticatable $user): bool
    {
        return $this->permissions->can($user, 'academic.class.view', $this->tenantContext->activeBranchId)
            || ($this->tenantContext->activeBranchId === null && $this->hasAnyAllowedBranchPermission($user, 'academic.class.view'));
    }

    public function view(Authenticatable $user, AcademicClass $academicClass): bool
    {
        return $this->allows($user, 'academic.class.view', $academicClass);
    }

    public function create(Authenticatable $user): bool
    {
        if ($this->tenantContext->activeBranchId === null) {
            return false;
        }

        return $this->permissions->can($user, 'academic.class.create', $this->tenantContext->activeBranchId);
    }

    public function update(Authenticatable $user, AcademicClass $academicClass): bool
    {
        return $this->allows($user, 'academic.class.update', $academicClass);
    }

    public function delete(Authenticatable $user, AcademicClass $academicClass): bool
    {
        return $this->allows($user, 'academic.class.delete', $academicClass);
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
