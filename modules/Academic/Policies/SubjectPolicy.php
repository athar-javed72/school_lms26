<?php

declare(strict_types=1);

namespace Modules\Academic\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Academic\Models\Subject;
use Modules\Core\Support\Authorization\BasePolicy;

final class SubjectPolicy extends BasePolicy
{
    public function viewAny(Authenticatable $user): bool
    {
        return $this->allows($user, 'academic.subject.view');
    }

    public function view(Authenticatable $user, Subject $subject): bool
    {
        return $this->allows($user, 'academic.subject.view', $subject);
    }

    public function create(Authenticatable $user): bool
    {
        return $this->allows($user, 'academic.subject.create');
    }

    public function update(Authenticatable $user, Subject $subject): bool
    {
        return $this->allows($user, 'academic.subject.update', $subject);
    }

    public function delete(Authenticatable $user, Subject $subject): bool
    {
        return $this->allows($user, 'academic.subject.delete', $subject);
    }

    public function importSubjects(Authenticatable $user): bool
    {
        return $this->allows($user, 'academic.subject.import');
    }
}
