<?php

declare(strict_types=1);

namespace Modules\Academic\Contracts;

use Modules\Academic\Models\AcademicClass;
use Modules\Academic\Models\Section;

/**
 * Contributed checks (e.g. Student enrollments in P04.1) that may block
 * deactivating an academic class or section. Return a translated reason to block, or null.
 */
interface ClassDeactivationCheck
{
    public function key(): string;

    public function checkClass(AcademicClass $class): ?string;

    public function checkSection(Section $section): ?string;
}
