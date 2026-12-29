<?php

declare(strict_types=1);

namespace Modules\Academic\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Academic\Models\AcademicClass;
use Modules\Academic\Models\Section;
use Modules\Core\Support\Authorization\BasePolicy;

final class SectionPolicy extends BasePolicy
{
    public function viewAny(Authenticatable $user): bool
    {
        return $this->permissions->can($user, 'academic.section.view', $this->tenantContext->activeBranchId)
            || ($this->tenantContext->activeBranchId === null && $this->hasAnyAllowedBranchPermission($user, 'academic.section.view'));
    }

    public function view(Authenticatable $user, Section $section): bool
    {
        return $this->allows($user, 'academic.section.view', $section);
    }

    public function create(Authenticatable $user, ?AcademicClass $academicClass = null): bool
    {
        if ($academicClass instanceof AcademicClass) {
            return $this->allows($user, 'academic.section.create', $academicClass);
        }

        if ($this->tenantContext->activeBranchId === null) {
            return false;
        }

        return $this->permissions->can($user, 'academic.section.create', $this->tenantContext->activeBranchId);
    }

    public function update(Authenticatable $user, Section $section): bool
    {
        return $this->allows($user, 'academic.section.update', $section);
    }

    public function delete(Authenticatable $user, Section $section): bool
    {
        return $this->allows($user, 'academic.section.delete', $section);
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
