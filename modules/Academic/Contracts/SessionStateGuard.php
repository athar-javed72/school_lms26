<?php

declare(strict_types=1);

namespace Modules\Academic\Contracts;

use Modules\Academic\Models\AcademicSession;

/**
 * Owner Decision D: single source of truth for whether records inside a session
 * may be created/reactivated or edited across planning, active, closing, and closed states.
 */
interface SessionStateGuard
{
    public function canCreateOrReactivate(AcademicSession $session): bool;

    public function canEdit(AcademicSession $session): bool;

    public function assertCanCreateOrReactivate(AcademicSession $session): void;

    public function assertCanEdit(AcademicSession $session): void;

    public function creationBlockedReason(AcademicSession $session): ?string;

    public function editBlockedReason(AcademicSession $session): ?string;
}
