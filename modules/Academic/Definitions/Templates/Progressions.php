<?php

declare(strict_types=1);

namespace Modules\Academic\Definitions\Templates;

use Modules\Academic\Enums\AcademicTrack;

/**
 * D06A A.4.2 progression path defaults per track (DEC-80).
 * Seeded only when both from_level and to_level exist in the institution.
 */
final class Progressions
{
    /**
     * @return list<array{from: string, to: string, track: AcademicTrack, is_default: bool}>
     */
    public static function all(): array
    {
        return [
            // Common ladder (PG to C8)
            ['from' => 'PG', 'to' => 'NUR', 'track' => AcademicTrack::Common, 'is_default' => true],
            ['from' => 'NUR', 'to' => 'PREP', 'track' => AcademicTrack::Common, 'is_default' => true],
            ['from' => 'PREP', 'to' => 'C1', 'track' => AcademicTrack::Common, 'is_default' => true],
            ['from' => 'C1', 'to' => 'C2', 'track' => AcademicTrack::Common, 'is_default' => true],
            ['from' => 'C2', 'to' => 'C3', 'track' => AcademicTrack::Common, 'is_default' => true],
            ['from' => 'C3', 'to' => 'C4', 'track' => AcademicTrack::Common, 'is_default' => true],
            ['from' => 'C4', 'to' => 'C5', 'track' => AcademicTrack::Common, 'is_default' => true],
            ['from' => 'C5', 'to' => 'C6', 'track' => AcademicTrack::Common, 'is_default' => true],
            ['from' => 'C6', 'to' => 'C7', 'track' => AcademicTrack::Common, 'is_default' => true],
            ['from' => 'C7', 'to' => 'C8', 'track' => AcademicTrack::Common, 'is_default' => true],

            // National track
            ['from' => 'C8', 'to' => 'C9', 'track' => AcademicTrack::National, 'is_default' => true],
            ['from' => 'C9', 'to' => 'C10', 'track' => AcademicTrack::National, 'is_default' => true],
            ['from' => 'C10', 'to' => 'I1', 'track' => AcademicTrack::National, 'is_default' => true],
            ['from' => 'I1', 'to' => 'I2', 'track' => AcademicTrack::National, 'is_default' => true],

            // Cambridge track
            ['from' => 'C8', 'to' => 'O1', 'track' => AcademicTrack::Cambridge, 'is_default' => true],
            ['from' => 'O1', 'to' => 'O2', 'track' => AcademicTrack::Cambridge, 'is_default' => true],
            ['from' => 'O2', 'to' => 'O3', 'track' => AcademicTrack::Cambridge, 'is_default' => false],
            ['from' => 'O2', 'to' => 'AS', 'track' => AcademicTrack::Cambridge, 'is_default' => true],
            ['from' => 'O3', 'to' => 'AS', 'track' => AcademicTrack::Cambridge, 'is_default' => true],
            ['from' => 'AS', 'to' => 'A2', 'track' => AcademicTrack::Cambridge, 'is_default' => true],

            // Cross-track progressions (D06A A.4.2)
            ['from' => 'O2', 'to' => 'I1', 'track' => AcademicTrack::National, 'is_default' => true],
            ['from' => 'O3', 'to' => 'I1', 'track' => AcademicTrack::National, 'is_default' => true],
            ['from' => 'C10', 'to' => 'AS', 'track' => AcademicTrack::Cambridge, 'is_default' => true],
        ];
    }
}
