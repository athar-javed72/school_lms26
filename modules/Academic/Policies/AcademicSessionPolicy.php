<?php

declare(strict_types=1);

namespace Modules\Academic\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Academic\Models\AcademicSession;
use Modules\Core\Support\Authorization\BasePolicy;
use Modules\Organization\Models\Institution;

final class AcademicSessionPolicy extends BasePolicy
{
    public function viewAny(Authenticatable $user): bool
    {
        return $this->institutionScope()->hasAnyGrant($user, 'academic.session.view');
    }

    public function view(Authenticatable $user, AcademicSession $session): bool
    {
        return $this->allows($user, 'academic.session.view', $session);
    }

    public function create(Authenticatable $user, ?Institution $institution = null): bool
    {
        if ($institution instanceof Institution) {
            return $this->recordMatchesOrganization($user, $institution)
                && $this->institutionScope()->allowsInstitution($user, 'academic.session.create', (int) $institution->id);
        }

        return $this->institutionScope()->hasAnyGrant($user, 'academic.session.create');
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
