<?php

declare(strict_types=1);

namespace Modules\Academic\Contracts;

use Modules\Academic\Models\Section;

/**
 * Returns active student enrollment counts per section.
 * Bound to ZeroSectionEnrollmentCounter until Student module implements it in PH-04.
 */
interface SectionEnrollmentCounter
{
    public function countActive(Section $section): int;

    /**
     * @param  list<int>  $sectionIds
     * @return array<int, int> Map of section_id => active enrollment count
     */
    public function countActiveMany(array $sectionIds): array;
}
