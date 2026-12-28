<?php

declare(strict_types=1);

namespace Modules\Academic\Definitions\Templates;

use Modules\Academic\Enums\SubjectType;
use Modules\Organization\Enums\InstitutionCurriculum;

/**
 * Subject master seed templates (D06 6.4.5, D06A A.5.3, Owner Decisions C, D, I).
 * Shared codes appear once. D06 defaults sit in subjects.default_components;
 * Cambridge paper splits sit in study_group_subjects.default_components.
 * No external syllabus numbers are stored here (P07.3).
 */
final class Subjects
{
    /** @var list<string> */
    private const THREE_PERIOD_CODES = ['ISL', 'ETH', 'TQ', 'PST', 'ART'];

    public static function defaultPeriods(string $code): int
    {
        return in_array($code, self::THREE_PERIOD_CODES, true) ? 3 : 5;
    }

    /**
     * @return list<array{code: string, name: string, max: int}>
     */
    public static function theoryComponents(): array
    {
        return [
            ['code' => 'TH', 'name' => 'Theory', 'max' => 100],
        ];
    }

    /**
     * @return list<array{code: string, name: string, max: int}>
     */
    public static function theoryPracticalComponents(): array
    {
        return [
            ['code' => 'TH', 'name' => 'Theory', 'max' => 75],
            ['code' => 'PR', 'name' => 'Practical', 'max' => 25],
        ];
    }

    /**
     * @return list<array{code: string, name: string, max: int}>
     */
    public static function twoPaperComponents(): array
    {
        return [
            ['code' => 'P1', 'name' => 'Paper 1', 'max' => 50],
            ['code' => 'P2', 'name' => 'Paper 2', 'max' => 50],
        ];
    }

    /**
     * @return list<array{code: string, name: string, max: int}>
     */
    public static function threeComponentPractical(): array
    {
        return [
            ['code' => 'P1', 'name' => 'Paper 1', 'max' => 33],
            ['code' => 'P2', 'name' => 'Paper 2', 'max' => 34],
            ['code' => 'PR', 'name' => 'Practical / ATP', 'max' => 33],
        ];
    }

    /**
     * @return list<array{code: string, name: string, max: int}>
     */
    public static function fourPaperComponents(): array
    {
        return [
            ['code' => 'P1', 'name' => 'Paper 1', 'max' => 25],
            ['code' => 'P2', 'name' => 'Paper 2', 'max' => 25],
            ['code' => 'P3', 'name' => 'Paper 3', 'max' => 25],
            ['code' => 'P4', 'name' => 'Paper 4', 'max' => 25],
        ];
    }

    /**
     * @return list<array{code: string, name: string, max: int}>
     */
    public static function aLevelScienceComponents(): array
    {
        return [
            ['code' => 'AS', 'name' => 'AS Papers', 'max' => 33],
            ['code' => 'A2', 'name' => 'A2 Papers', 'max' => 34],
            ['code' => 'PR', 'name' => 'Practical', 'max' => 33],
        ];
    }

    /**
     * @return list<array{
     *     code: string,
     *     name: string,
     *     name_ur: string,
     *     type: SubjectType,
     *     default_components: list<array{code: string, name: string, max: int}>,
     *     is_board_subject: bool,
     *     scope: 'common'|'national'|'cambridge'
     * }>
     */
    public static function all(InstitutionCurriculum $curriculum): array
    {
        $accName = $curriculum === InstitutionCurriculum::Cambridge
            ? 'Accounting'
            : 'Principles of Accounting';
        $accNameUr = $curriculum === InstitutionCurriculum::Cambridge
            ? 'اکاؤنٹنگ'
            : 'اصول حسابداری';

        $catalog = [
            // Shared lower-level subjects (non-board, used by GEN)
            self::row('GK', 'General Knowledge', 'معلومات عامہ', SubjectType::Theory, self::theoryComponents(), false, 'common'),
            self::row('SST', 'Social Studies', 'معاشرتی علوم', SubjectType::Theory, self::theoryComponents(), false, 'common'),
            self::row('HG', 'History and Geography', 'تاریخ اور جغرافیہ', SubjectType::Theory, self::theoryComponents(), false, 'common'),
            self::row('ART', 'Art', 'فنون لطیفہ', SubjectType::Theory, self::theoryComponents(), false, 'common'),

            // Core subjects shared across GEN / national / cambridge
            self::row('ENG', 'English', 'انگریزی', SubjectType::Theory, self::theoryComponents(), true, 'common'),
            self::row('URD', 'Urdu', 'اردو', SubjectType::Theory, self::theoryComponents(), true, 'common'),
            self::row('ISL', 'Islamiyat', 'اسلامیات', SubjectType::Theory, self::theoryComponents(), true, 'common'),
            self::row('ETH', 'Ethics', 'اخلاقیات', SubjectType::Theory, self::theoryComponents(), true, 'common'),
            self::row('TQ', 'Tarjama-tul-Quran', 'ترجمۃ القرآن', SubjectType::Theory, self::theoryComponents(), true, 'common'),
            self::row('PST', 'Pakistan Studies', 'مطالعہ پاکستان', SubjectType::Theory, self::theoryComponents(), true, 'common'),
            self::row('MTH', 'Mathematics', 'ریاضی', SubjectType::Theory, self::theoryComponents(), true, 'common'),
            self::row('GSCI', 'General Science', 'جنرل سائنس', SubjectType::Theory, self::theoryComponents(), true, 'common'),
            self::row('CS', 'Computer Science', 'کمپیوٹر سائنس', SubjectType::TheoryPractical, self::theoryPracticalComponents(), true, 'common'),

            // Shared codes between D06 and D06A (single row per institution, D06 defaults)
            self::row('PHY', 'Physics', 'طبیعیات', SubjectType::TheoryPractical, self::theoryPracticalComponents(), true, 'common'),
            self::row('CHE', 'Chemistry', 'کیمیا', SubjectType::TheoryPractical, self::theoryPracticalComponents(), true, 'common'),
            self::row('BIO', 'Biology', 'حیاتیات', SubjectType::TheoryPractical, self::theoryPracticalComponents(), true, 'common'),
            self::row('ECO', 'Economics', 'معاشیات', SubjectType::Theory, self::theoryComponents(), true, 'common'),
            self::row('ACC', $accName, $accNameUr, SubjectType::Theory, self::theoryComponents(), true, 'common'),
            self::row('SOC', 'Sociology', 'عمرانیات', SubjectType::Theory, self::theoryComponents(), true, 'common'),
            self::row('PSY', 'Psychology', 'نفسیات', SubjectType::TheoryPractical, self::theoryPracticalComponents(), true, 'common'),

            // National D06 subjects
            self::row('GMTH', 'General Mathematics', 'جنرل ریاضی', SubjectType::Theory, self::theoryComponents(), true, 'national'),
            self::row('STAT', 'Statistics', 'شماریات', SubjectType::TheoryPractical, self::theoryPracticalComponents(), true, 'national'),
            self::row('COM', 'Principles of Commerce', 'اصول تجارت', SubjectType::Theory, self::theoryComponents(), true, 'national'),
            self::row('BMTH', 'Business Mathematics', 'کاروباری ریاضی', SubjectType::Theory, self::theoryComponents(), true, 'national'),
            self::row('BSTAT', 'Business Statistics', 'کاروباری شماریات', SubjectType::Theory, self::theoryComponents(), true, 'national'),
            self::row('EDU', 'Education', 'تعلیم', SubjectType::Theory, self::theoryComponents(), true, 'national'),
            self::row('CIV', 'Civics', 'شہریت', SubjectType::Theory, self::theoryComponents(), true, 'national'),
            self::row('GEO', 'Geography', 'جغرافیہ', SubjectType::Theory, self::theoryComponents(), true, 'national'),
            self::row('IST', 'Islamic Studies', 'مطالعہ اسلام', SubjectType::Theory, self::theoryComponents(), true, 'national'),
            self::row('HPE', 'Health and Physical Education', 'صحت و جسمانی تعلیم', SubjectType::TheoryPractical, self::theoryPracticalComponents(), true, 'national'),
            self::row('FART', 'Fine Arts', 'فنون لطیفہ (اختیاری)', SubjectType::TheoryPractical, self::theoryPracticalComponents(), true, 'national'),
            self::row('PER', 'Persian', 'فارسی', SubjectType::Theory, self::theoryComponents(), true, 'national'),
            self::row('ARB', 'Arabic', 'عربی', SubjectType::Theory, self::theoryComponents(), true, 'national'),
            self::row('PUN', 'Punjabi', 'پنجابی', SubjectType::Theory, self::theoryComponents(), true, 'national'),
            self::row('HEC', 'Elements of Home Economics', 'مبادیات ہوم اکنامکس', SubjectType::TheoryPractical, self::theoryPracticalComponents(), true, 'national'),
            self::row('PHYG', 'Physiology and Hygiene', 'فعلیات و حفظان صحت', SubjectType::Theory, self::theoryComponents(), true, 'national'),
            self::row('HSC', 'Health Sciences', 'ہیلتھ سائنسز', SubjectType::TheoryPractical, self::theoryPracticalComponents(), true, 'national'),
            self::row('AGR', 'Agriculture Science', 'زرعی سائنس', SubjectType::TheoryPractical, self::theoryPracticalComponents(), true, 'national'),
            self::row('FDN', 'Fashion Design', 'فیشن ڈیزائن', SubjectType::TheoryPractical, self::theoryPracticalComponents(), true, 'national'),
            self::row('BNK', 'Banking', 'بینکاری', SubjectType::Theory, self::theoryComponents(), true, 'national'),
            self::row('CST', 'Computer Studies', 'کمپیوٹر اسٹڈیز', SubjectType::TheoryPractical, self::theoryPracticalComponents(), true, 'national'),

            // Cambridge-only D06A subjects
            self::row('ENGL', 'English Language', 'انگریزی زبان', SubjectType::Theory, self::twoPaperComponents(), true, 'cambridge'),
            self::row('URD1', 'Urdu First Language', 'اردو پہلی زبان', SubjectType::Theory, self::twoPaperComponents(), true, 'cambridge'),
            self::row('URD2', 'Urdu Second Language', 'اردو دوسری زبان', SubjectType::Theory, self::twoPaperComponents(), true, 'cambridge'),
            self::row('AMTH', 'Additional Mathematics', 'اضافی ریاضی', SubjectType::Theory, self::twoPaperComponents(), true, 'cambridge'),
            self::row('BST', 'Business Studies', 'بزنس اسٹڈیز', SubjectType::Theory, self::twoPaperComponents(), true, 'cambridge'),
            self::row('COMM', 'Commerce', 'کامرس', SubjectType::Theory, self::twoPaperComponents(), true, 'cambridge'),
            self::row('STATO', 'Statistics (O Level)', 'شماریات (او لیول)', SubjectType::Theory, self::twoPaperComponents(), true, 'cambridge'),
            self::row('LIT', 'Literature in English', 'انگریزی ادب', SubjectType::Theory, self::twoPaperComponents(), true, 'cambridge'),
            self::row('FMTH', 'Further Mathematics', 'اعلیٰ ریاضی', SubjectType::Theory, self::fourPaperComponents(), true, 'cambridge'),
            self::row('BUS', 'Business', 'بزنس', SubjectType::Theory, self::fourPaperComponents(), true, 'cambridge'),
            self::row('IT', 'Information Technology', 'انفارمیشن ٹیکنالوجی', SubjectType::TheoryPractical, self::fourPaperComponents(), true, 'cambridge'),
            self::row('URDA', 'Urdu Language and Literature', 'اردو زبان و ادب', SubjectType::Theory, self::fourPaperComponents(), true, 'cambridge'),
            self::row('EGP', 'English General Paper', 'انگریزی جنرل پیپر', SubjectType::Theory, self::twoPaperComponents(), true, 'cambridge'),
            self::row('LAW', 'Law', 'قانون', SubjectType::Theory, self::fourPaperComponents(), true, 'cambridge'),
        ];

        return array_values(array_filter(
            $catalog,
            static fn (array $subject): bool => match ($curriculum) {
                InstitutionCurriculum::National => in_array($subject['scope'], ['common', 'national'], true),
                InstitutionCurriculum::Cambridge => in_array($subject['scope'], ['common', 'cambridge'], true),
                InstitutionCurriculum::Dual => true,
            },
        ));
    }

    /**
     * @param  list<array{code: string, name: string, max: int}>  $components
     * @return array{
     *     code: string,
     *     name: string,
     *     name_ur: string,
     *     type: SubjectType,
     *     default_components: list<array{code: string, name: string, max: int}>,
     *     is_board_subject: bool,
     *     scope: 'common'|'national'|'cambridge'
     * }
     */
    private static function row(
        string $code,
        string $name,
        string $nameUr,
        SubjectType $type,
        array $components,
        bool $isBoardSubject,
        string $scope,
    ): array {
        return [
            'code' => $code,
            'name' => $name,
            'name_ur' => $nameUr,
            'type' => $type,
            'default_components' => $components,
            'is_board_subject' => $isBoardSubject,
            'scope' => $scope,
        ];
    }
}
