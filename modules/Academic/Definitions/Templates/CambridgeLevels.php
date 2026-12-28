<?php

declare(strict_types=1);

namespace Modules\Academic\Definitions\Templates;

use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Enums\EducationStage;
use Modules\Organization\Enums\InstitutionCurriculum;
use Modules\Organization\Enums\InstitutionType;

/**
 * D06A A.4.1 education levels seed template for Cambridge and dual institutions.
 * PG to C8 are shared with track common (DEC-77); O1 to A2 carry track cambridge (O3 inactive).
 */
final class CambridgeLevels
{
    /**
     * @return list<array{
     *     code: string,
     *     name: string,
     *     name_ur: string,
     *     display_order: int,
     *     stage: EducationStage,
     *     track: AcademicTrack,
     *     grade_equivalent: int|null,
     *     is_external_exam_level: bool,
     *     has_board_assessment: bool,
     *     student_login_default: bool,
     *     is_active: bool
     * }>
     */
    public static function cambridgeOnly(): array
    {
        return [
            self::row('O1', 'O Level I', 'او لیول اول', 12, EducationStage::Secondary, 9, false, true),
            self::row('O2', 'O Level II', 'او لیول دوم', 13, EducationStage::Secondary, 10, true, true),
            self::row('O3', 'O Level III', 'او لیول سوم', 14, EducationStage::Secondary, 11, true, false),
            self::row('AS', 'AS Level', 'اے ایس لیول', 15, EducationStage::HigherSecondary, 12, true, true),
            self::row('A2', 'A2 Level', 'اے ٹو لیول', 16, EducationStage::HigherSecondary, 13, true, true),
        ];
    }

    /**
     * @return list<array{
     *     code: string,
     *     name: string,
     *     name_ur: string,
     *     display_order: int,
     *     stage: EducationStage,
     *     track: AcademicTrack,
     *     grade_equivalent: int|null,
     *     is_external_exam_level: bool,
     *     has_board_assessment: bool,
     *     student_login_default: bool,
     *     is_active: bool
     * }>
     */
    public static function forCurriculumAndType(InstitutionCurriculum $curriculum, InstitutionType $type): array
    {
        if ($curriculum === InstitutionCurriculum::National) {
            return NationalLevels::forInstitutionType($type);
        }

        if ($curriculum === InstitutionCurriculum::Cambridge) {
            if ($type === InstitutionType::College) {
                return array_values(array_filter(
                    self::cambridgeOnly(),
                    static fn (array $level): bool => in_array($level['code'], ['AS', 'A2'], true),
                ));
            }

            return array_merge(NationalLevels::commonLevels(), self::cambridgeOnly());
        }

        // Dual curriculum (DEC-78 + Owner Decision E):
        // school: 18 (PG..C8, C9, C10, O1..A2)
        // college: 4 (I1, I2, AS, A2)
        // school_and_college: 20 (PG..C8, C9, C10, I1, I2, O1..A2)
        $national = NationalLevels::forInstitutionType($type);
        $cambridge = $type === InstitutionType::College
            ? array_values(array_filter(
                self::cambridgeOnly(),
                static fn (array $level): bool => in_array($level['code'], ['AS', 'A2'], true),
            ))
            : self::cambridgeOnly();

        $merged = array_merge($national, $cambridge);
        $order = 1;
        foreach ($merged as &$level) {
            $level['display_order'] = $order++;
        }
        unset($level);

        return $merged;
    }

    /**
     * @return array{
     *     code: string,
     *     name: string,
     *     name_ur: string,
     *     display_order: int,
     *     stage: EducationStage,
     *     track: AcademicTrack,
     *     grade_equivalent: int|null,
     *     is_external_exam_level: bool,
     *     has_board_assessment: bool,
     *     student_login_default: bool,
     *     is_active: bool
     * }
     */
    private static function row(
        string $code,
        string $name,
        string $nameUr,
        int $displayOrder,
        EducationStage $stage,
        int $gradeEquivalent,
        bool $isExternalExamLevel,
        bool $isActive,
    ): array {
        return [
            'code' => $code,
            'name' => $name,
            'name_ur' => $nameUr,
            'display_order' => $displayOrder,
            'stage' => $stage,
            'track' => AcademicTrack::Cambridge,
            'grade_equivalent' => $gradeEquivalent,
            'is_external_exam_level' => $isExternalExamLevel,
            'has_board_assessment' => false,
            'student_login_default' => true,
            'is_active' => $isActive,
        ];
    }
}
