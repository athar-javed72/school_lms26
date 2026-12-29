<?php

declare(strict_types=1);

namespace Modules\Academic\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Academic\Models\AcademicClass;
use Modules\Academic\Models\ClassSubject;
use Modules\Core\Support\Authorization\BasePolicy;

final class ClassSubjectPolicy extends BasePolicy
{
    public function viewAny(Authenticatable $user): bool
    {
        return $this->permissions->can($user, 'academic.class_subject.view', $this->tenantContext->activeBranchId)
            || ($this->tenantContext->activeBranchId === null && $this->hasAnyAllowedBranchPermission($user, 'academic.class_subject.view'));
    }

    public function view(Authenticatable $user, ClassSubject|AcademicClass $record): bool
    {
        return $this->allows($user, 'academic.class_subject.view', $record);
    }

    public function create(Authenticatable $user, ?AcademicClass $academicClass = null): bool
    {
        if ($academicClass instanceof AcademicClass) {
            return $this->allows($user, 'academic.class_subject.create', $academicClass);
        }

        if ($this->tenantContext->activeBranchId === null) {
            return false;
        }

        return $this->permissions->can($user, 'academic.class_subject.create', $this->tenantContext->activeBranchId);
    }

    public function update(Authenticatable $user, ClassSubject|AcademicClass $record): bool
    {
        return $this->allows($user, 'academic.class_subject.update', $record);
    }

    public function delete(Authenticatable $user, ClassSubject|AcademicClass $record): bool
    {
        return $this->allows($user, 'academic.class_subject.delete', $record);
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
