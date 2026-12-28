<?php

declare(strict_types=1);

namespace Modules\Academic\Definitions\Templates;

use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Enums\EducationStage;
use Modules\Organization\Enums\InstitutionType;

/**
 * D06 6.3 education levels seed template (15 levels: PG to I2).
 * Levels PG to C8 carry track common (DEC-77); C9 to I2 carry track national.
 */
final class NationalLevels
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
    public static function all(): array
    {
        return [
            self::row('PG', 'Playgroup', 'پلے گروپ', 1, EducationStage::PrePrimary, AcademicTrack::Common, null, false, false, false),
            self::row('NUR', 'Nursery', 'نرسری', 2, EducationStage::PrePrimary, AcademicTrack::Common, null, false, false, false),
            self::row('PREP', 'Prep / KG', 'پریپ', 3, EducationStage::PrePrimary, AcademicTrack::Common, null, false, false, false),
            self::row('C1', 'Class 1', 'جماعت اول', 4, EducationStage::Primary, AcademicTrack::Common, 1, false, false, false),
            self::row('C2', 'Class 2', 'جماعت دوم', 5, EducationStage::Primary, AcademicTrack::Common, 2, false, false, false),
            self::row('C3', 'Class 3', 'جماعت سوم', 6, EducationStage::Primary, AcademicTrack::Common, 3, false, false, false),
            self::row('C4', 'Class 4', 'جماعت چہارم', 7, EducationStage::Primary, AcademicTrack::Common, 4, false, false, true),
            self::row('C5', 'Class 5', 'جماعت پنجم', 8, EducationStage::Primary, AcademicTrack::Common, 5, false, false, true),
            self::row('C6', 'Class 6', 'جماعت ششم', 9, EducationStage::Middle, AcademicTrack::Common, 6, false, false, true),
            self::row('C7', 'Class 7', 'جماعت ہفتم', 10, EducationStage::Middle, AcademicTrack::Common, 7, false, false, true),
            self::row('C8', 'Class 8', 'جماعت ہشتم', 11, EducationStage::Middle, AcademicTrack::Common, 8, false, false, true),
            self::row('C9', 'Class 9', 'جماعت نہم', 12, EducationStage::Secondary, AcademicTrack::National, 9, true, false, true),
            self::row('C10', 'Class 10', 'جماعت دہم', 13, EducationStage::Secondary, AcademicTrack::National, 10, true, false, true),
            self::row('I1', 'Intermediate Part 1', 'انٹرمیڈیٹ حصہ اول', 14, EducationStage::HigherSecondary, AcademicTrack::National, 11, true, false, true),
            self::row('I2', 'Intermediate Part 2', 'انٹرمیڈیٹ حصہ دوم', 15, EducationStage::HigherSecondary, AcademicTrack::National, 12, true, false, true),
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
    public static function forInstitutionType(InstitutionType $type): array
    {
        return array_values(array_filter(
            self::all(),
            static function (array $level) use ($type): bool {
                $isCollege = in_array($level['code'], ['I1', 'I2'], true);

                return match ($type) {
                    InstitutionType::School => ! $isCollege,
                    InstitutionType::College => $isCollege,
                    InstitutionType::SchoolAndCollege => true,
                };
            },
        ));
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
    public static function commonLevels(): array
    {
        return array_values(array_filter(
            self::all(),
            static fn (array $level): bool => $level['track'] === AcademicTrack::Common,
        ));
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
        AcademicTrack $track,
        ?int $gradeEquivalent,
        bool $isExternalExamLevel,
        bool $hasBoardAssessment,
        bool $studentLoginDefault,
        bool $isActive = true,
    ): array {
        return [
            'code' => $code,
            'name' => $name,
            'name_ur' => $nameUr,
            'display_order' => $displayOrder,
            'stage' => $stage,
            'track' => $track,
            'grade_equivalent' => $gradeEquivalent,
            'is_external_exam_level' => $isExternalExamLevel,
            'has_board_assessment' => $hasBoardAssessment,
            'student_login_default' => $studentLoginDefault,
            'is_active' => $isActive,
        ];
    }
}
