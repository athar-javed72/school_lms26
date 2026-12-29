<?php

declare(strict_types=1);

namespace Modules\Academic\Contracts;

use Modules\Academic\Models\AcademicSession;
use Modules\Organization\Models\Institution;

/**
 * Owner Decision E: resolves the staff user's selected or default academic session
 * per institution (used by Student, Attendance, Fee, and Examination modules).
 */
interface CurrentSessionResolver
{
    public function defaultForInstitution(Institution $institution): ?AcademicSession;

    public function currentForInstitution(Institution $institution): ?AcademicSession;

    /**
     * @return array<int, AcademicSession|null> Map of institution_id => current session (or null)
     */
    public function currentByInstitution(): array;

    public function isNonDefault(Institution $institution): bool;

    public function selectForInstitution(Institution $institution, AcademicSession $session): void;

    public function clearForInstitution(Institution $institution): void;
}
