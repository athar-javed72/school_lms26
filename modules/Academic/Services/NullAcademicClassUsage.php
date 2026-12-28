<?php

declare(strict_types=1);

namespace Modules\Academic\Services;

use Modules\Academic\Contracts\AcademicClassUsage;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\EducationLevel;

/**
 * Default implementation until P03.2 creates academic_classes.
 */
final class NullAcademicClassUsage implements AcademicClassUsage
{
    public function sessionHasClasses(AcademicSession $session): bool
    {
        return false;
    }

    public function levelUsedByActiveSession(EducationLevel $level): bool
    {
        return false;
    }
}
