<?php

declare(strict_types=1);

namespace Modules\Academic\Contracts;

use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\EducationLevel;

/**
 * Reports whether academic classes reference a session or education level.
 * P03.1 ships NullAcademicClassUsage (always false); P03.2 replaces the binding.
 */
interface AcademicClassUsage
{
    public function sessionHasClasses(AcademicSession $session): bool;

    public function levelUsedByActiveSession(EducationLevel $level): bool;
}
