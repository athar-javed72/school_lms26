<?php

declare(strict_types=1);

namespace Modules\Academic\Services;

use Modules\Academic\Contracts\SectionEnrollmentCounter;
use Modules\Academic\Models\Section;

/**
 * Default binding until Student module provides active enrollment counts in PH-04.
 */
final class ZeroSectionEnrollmentCounter implements SectionEnrollmentCounter
{
    public function countActive(Section $section): int
    {
        unset($section);

        return 0;
    }

    public function countActiveMany(array $sectionIds): array
    {
        $counts = [];
        foreach ($sectionIds as $id) {
            $counts[(int) $id] = 0;
        }

        return $counts;
    }
}
