<?php

declare(strict_types=1);

namespace Modules\Academic\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Academic\Models\AcademicSession;
use Modules\Core\Support\Authorization\BasePolicy;

final class AcademicSessionPolicy extends BasePolicy
{
    public function viewAny(Authenticatable $user): bool
    {
        return $this->allows($user, 'academic.session.view');
    }

    public function view(Authenticatable $user, AcademicSession $session): bool
    {
        return $this->allows($user, 'academic.session.view', $session);
    }

    public function create(Authenticatable $user): bool
    {
        return $this->allows($user, 'academic.session.create');
    }

    public function update(Authenticatable $user, AcademicSession $session): bool
    {
        return $this->allows($user, 'academic.session.update', $session);
    }

    public function delete(Authenticatable $user, AcademicSession $session): bool
    {
        return $this->allows($user, 'academic.session.delete', $session);
    }

    public function manage(Authenticatable $user, AcademicSession $session): bool
    {
        return $this->allows($user, 'academic.session.manage', $session);
    }
}
