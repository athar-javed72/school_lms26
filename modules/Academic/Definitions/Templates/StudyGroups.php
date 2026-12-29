<?php

declare(strict_types=1);

namespace Modules\Academic\Definitions\Templates;

use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Enums\SubjectRequirement;
use Modules\Academic\Enums\TargetQualification;
use Modules\Organization\Enums\InstitutionCurriculum;

/**
 * Study groups, elective buckets (option blocks), and subject mappings per level.
 * Follows D06 6.4, D06A A.5, and Owner Decisions B, C, D, E, F, I.
 */
final class StudyGroups
{
    /**
     * Owner Decision B short names for class name generation (NULL means use full name).
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const SHORT_NAMES = [
        'MSCI' => ['Science', 'سائنس'],
        'MCS' => ['Computer Science', 'کمپیوٹر سائنس'],
        'MART' => ['Arts', 'آرٹس'],
        'MHS' => ['Health Sciences', 'ہیلتھ سائنسز'],
        'MAG' => ['Agriculture', 'زراعت'],
        'MFD' => ['Fashion Design', 'فیشن ڈیزائن'],
        'FSPM' => ['Pre-Medical', 'پری میڈیکل'],
        'FSPE' => ['Pre-Engineering', 'پری انجینئرنگ'],
        'ICS' => ['ICS', 'آئی سی ایس'],
        'ICOM' => ['I.Com', 'آئی کام'],
        'FA' => ['FA', 'ایف اے'],
        'AL_PM' => ['Pre-Medical', 'پری میڈیکل'],
        'AL_PE' => ['Pre-Engineering', 'پری انجینئرنگ'],
        'AL_CS' => ['Computer Science', 'کمپیوٹر سائنس'],
        'AL_BUS' => ['Business', 'بزنس'],
        'AL_GEN' => ['General', 'جنرل'],
    ];

    /**
     * @return array{0: string|null, 1: string|null}
     */
    public static function shortNamesForCode(string $code): array
    {
        return self::SHORT_NAMES[$code] ?? [null, null];
    }

    /**
     * @return list<array{
     *     code: string,
     *     name: string,
     *     name_ur: string,
     *     track: AcademicTrack,
     *     is_system: bool,
     *     is_active: bool,
     *     levels: list<string>,
     *     buckets: list<array{
     *         level: string,
     *         bucket_code: string,
     *         label: string,
     *         label_ur: string,
     *         min_choices: int,
     *         max_choices: int,
     *         timetable_block_label: string|null
     *     }>,
     *     subjects: list<array{
     *         level: string,
     *         subject_code: string,
     *         requirement: SubjectRequirement,
     *         alternative_set: string|null,
     *         elective_bucket: string|null,
     *         default_periods_per_week: int,
     *         default_components: list<array{code: string, name: string, max: int}>|null,
     *         default_qualification: TargetQualification|null,
     *         sort_order: int
     *     }>
     * }>
     */
    public static function forCurriculum(InstitutionCurriculum $curriculum): array
    {
        $groups = [self::generalGroup()];

        if ($curriculum === InstitutionCurriculum::National || $curriculum === InstitutionCurriculum::Dual) {
            $groups = array_merge($groups, self::matricGroups(), self::intermediateGroups());
        }

        if ($curriculum === InstitutionCurriculum::Cambridge || $curriculum === InstitutionCurriculum::Dual) {
            $groups[] = self::oLevelGroup();
            $groups = array_merge($groups, self::aLevelGroups());
        }

        return $groups;
    }

    /**
     * @return array<string, mixed>
     */
    private static function generalGroup(): array
    {
        $levels = ['PG', 'NUR', 'PREP', 'C1', 'C2', 'C3', 'C4', 'C5', 'C6', 'C7', 'C8'];
        $subjects = [];

        foreach (['PG', 'NUR', 'PREP'] as $lvl) {
            $order = 10;
            foreach (['ENG', 'URD', 'MTH', 'GK', 'ISL', 'ART'] as $code) {
                $subjects[] = self::map($lvl, $code, SubjectRequirement::Compulsory, null, null, null, null, $order);
                $order += 10;
            }
        }

        foreach (['C1', 'C2', 'C3'] as $lvl) {
            $order = 10;
            foreach (['ENG', 'URD', 'MTH', 'GK'] as $code) {
                $subjects[] = self::map($lvl, $code, SubjectRequirement::Compulsory, null, null, null, null, $order);
                $order += 10;
            }
            $subjects[] = self::map($lvl, 'ISL', SubjectRequirement::Compulsory, 'religion', null, null, null, $order);
            $order += 10;
            $subjects[] = self::map($lvl, 'ETH', SubjectRequirement::Compulsory, 'religion', null, null, null, $order);
        }

        foreach (['C4', 'C5'] as $lvl) {
            $order = 10;
            foreach (['ENG', 'URD', 'MTH', 'GSCI', 'SST'] as $code) {
                $subjects[] = self::map($lvl, $code, SubjectRequirement::Compulsory, null, null, null, null, $order);
                $order += 10;
            }
            $subjects[] = self::map($lvl, 'ISL', SubjectRequirement::Compulsory, 'religion', null, null, null, $order);
            $order += 10;
            $subjects[] = self::map($lvl, 'ETH', SubjectRequirement::Compulsory, 'religion', null, null, null, $order);
        }

        foreach (['C6', 'C7', 'C8'] as $lvl) {
            $order = 10;
            foreach (['ENG', 'URD', 'MTH', 'GSCI', 'HG', 'CS'] as $code) {
                $subjects[] = self::map($lvl, $code, SubjectRequirement::Compulsory, null, null, null, null, $order);
                $order += 10;
            }
            $subjects[] = self::map($lvl, 'ISL', SubjectRequirement::Compulsory, 'religion', null, null, null, $order);
            $order += 10;
            $subjects[] = self::map($lvl, 'ETH', SubjectRequirement::Compulsory, 'religion', null, null, null, $order);
            $order += 10;
            $subjects[] = self::map($lvl, 'TQ', SubjectRequirement::Compulsory, 'religion_quran', null, null, null, $order);
        }

        return [
            'code' => 'GEN',
            'name' => 'General',
            'name_ur' => 'عمومی',
            'track' => AcademicTrack::Common,
            'is_system' => true,
            'is_active' => true,
            'levels' => $levels,
            'buckets' => [],
            'subjects' => $subjects,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function matricGroups(): array
    {
        $levels = ['C9', 'C10'];

        return [
            self::matricGroup('MSCI', 'Science', 'سائنس', true, ['MTH', 'PHY', 'CHE'], [
                ['code' => 'science_choice', 'label' => 'Science elective', 'label_ur' => 'سائنس اختیاری مضمون', 'min' => 1, 'max' => 1, 'block' => null, 'subjects' => ['BIO', 'CS']],
            ], $levels),
            self::matricGroup('MCS', 'Computer Science', 'کمپیوٹر سائنس', true, ['MTH', 'PHY', 'CHE', 'CS'], [], $levels),
            self::matricGroup('MART', 'Arts / Humanities', 'آرٹس و ہیومینٹیز', true, ['GMTH', 'GSCI'], [
                ['code' => 'arts_electives', 'label' => 'Arts electives', 'label_ur' => 'آرٹس اختیاری مضامین', 'min' => 2, 'max' => 2, 'block' => null, 'subjects' => ['EDU', 'CIV', 'ECO', 'GEO', 'HEC', 'PHYG', 'PER', 'ARB']],
            ], $levels),
            self::matricGroup('MHS', 'Health Sciences', 'ہیلتھ سائنسز', false, ['PHY', 'CHE', 'BIO', 'HSC'], [], $levels),
            self::matricGroup('MAG', 'Agriculture', 'زراعت', false, ['PHY', 'CHE', 'BIO', 'AGR'], [], $levels),
            self::matricGroup('MFD', 'Fashion Design', 'فیشن ڈیزائن', false, ['GMTH', 'GSCI', 'CS', 'FDN'], [], $levels),
        ];
    }

    /**
     * @param  list<string>  $groupCompulsory
     * @param  list<array{code: string, label: string, label_ur: string, min: int, max: int, block: string|null, subjects: list<string>}>  $bucketSpecs
     * @param  list<string>  $levels
     * @return array<string, mixed>
     */
    private static function matricGroup(
        string $code,
        string $name,
        string $nameUr,
        bool $isActive,
        array $groupCompulsory,
        array $bucketSpecs,
        array $levels,
    ): array {
        $buckets = [];
        $subjects = [];

        foreach ($levels as $lvl) {
            $order = 10;
            foreach (['ENG', 'URD'] as $sub) {
                $subjects[] = self::map($lvl, $sub, SubjectRequirement::Compulsory, null, null, null, null, $order);
                $order += 10;
            }
            $subjects[] = self::map($lvl, 'ISL', SubjectRequirement::Compulsory, 'religion', null, null, null, $order);
            $order += 10;
            $subjects[] = self::map($lvl, 'ETH', SubjectRequirement::Compulsory, 'religion', null, null, null, $order);
            $order += 10;
            $subjects[] = self::map($lvl, 'TQ', SubjectRequirement::Compulsory, 'religion_quran', null, null, null, $order);
            $order += 10;
            if ($lvl === 'C10') {
                $subjects[] = self::map($lvl, 'PST', SubjectRequirement::Compulsory, null, null, null, null, $order);
                $order += 10;
            }

            foreach ($groupCompulsory as $sub) {
                $subjects[] = self::map($lvl, $sub, SubjectRequirement::Compulsory, null, null, null, null, $order);
                $order += 10;
            }

            foreach ($bucketSpecs as $spec) {
                $buckets[] = [
                    'level' => $lvl,
                    'bucket_code' => $spec['code'],
                    'label' => $spec['label'],
                    'label_ur' => $spec['label_ur'],
                    'min_choices' => $spec['min'],
                    'max_choices' => $spec['max'],
                    'timetable_block_label' => $spec['block'],
                ];

                foreach ($spec['subjects'] as $sub) {
                    $subjects[] = self::map($lvl, $sub, SubjectRequirement::Elective, null, $spec['code'], null, null, $order);
                    $order += 10;
                }
            }
        }

        return [
            'code' => $code,
            'name' => $name,
            'name_ur' => $nameUr,
            'track' => AcademicTrack::National,
            'is_system' => false,
            'is_active' => $isActive,
            'levels' => $levels,
            'buckets' => $buckets,
            'subjects' => $subjects,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function intermediateGroups(): array
    {
        return [
            self::interGroup('FSPM', 'F.Sc Pre-Medical', 'ایف ایس سی پری میڈیکل', ['PHY', 'CHE', 'BIO'], [], [], []),
            self::interGroup('FSPE', 'F.Sc Pre-Engineering', 'ایف ایس سی پری انجینئرنگ', ['PHY', 'CHE', 'MTH'], [], [], []),
            self::interGroup('ICS', 'ICS', 'آئی سی ایس', ['MTH', 'CS'], [], [], [
                ['code' => 'ics_choice', 'label' => 'ICS elective', 'label_ur' => 'آئی سی ایس اختیاری مضمون', 'min' => 1, 'max' => 1, 'block' => null, 'subjects' => ['PHY', 'STAT', 'ECO']],
            ]),
            self::interGroup('ICOM', 'I.Com', 'آئی کام', ['ACC', 'ECO', 'COM'], ['BMTH'], ['BSTAT'], [
                ['code' => 'icom_choice', 'label' => 'Commerce elective', 'label_ur' => 'کامرس اختیاری مضمون', 'min' => 1, 'max' => 1, 'block' => null, 'subjects' => ['BNK', 'CST']],
            ]),
            self::interGroup('FA', 'FA / Humanities', 'ایف اے / ہیومینٹیز', [], [], [], [
                ['code' => 'fa_electives', 'label' => 'Humanities electives', 'label_ur' => 'ہیومینٹیز اختیاری مضامین', 'min' => 3, 'max' => 3, 'block' => null, 'subjects' => ['EDU', 'ECO', 'CIV', 'PSY', 'SOC', 'IST', 'CS', 'HPE', 'FART', 'PUN', 'PER', 'ARB']],
            ]),
        ];
    }

    /**
     * @param  list<string>  $bothCompulsory
     * @param  list<string>  $part1Only
     * @param  list<string>  $part2Only
     * @param  list<array{code: string, label: string, label_ur: string, min: int, max: int, block: string|null, subjects: list<string>}>  $bucketSpecs
     * @return array<string, mixed>
     */
    private static function interGroup(
        string $code,
        string $name,
        string $nameUr,
        array $bothCompulsory,
        array $part1Only,
        array $part2Only,
        array $bucketSpecs,
    ): array {
        $levels = ['I1', 'I2'];
        $buckets = [];
        $subjects = [];

        foreach ($levels as $lvl) {
            $order = 10;
            foreach (['ENG', 'URD'] as $sub) {
                $subjects[] = self::map($lvl, $sub, SubjectRequirement::Compulsory, null, null, null, null, $order);
                $order += 10;
            }
            if ($lvl === 'I1') {
                // Owner Decision B: Part 1 religion = ISL only; religion_quran = TQ, ETH
                $subjects[] = self::map($lvl, 'ISL', SubjectRequirement::Compulsory, 'religion', null, null, null, $order);
                $order += 10;
            } else {
                $subjects[] = self::map($lvl, 'PST', SubjectRequirement::Compulsory, null, null, null, null, $order);
                $order += 10;
            }
            $subjects[] = self::map($lvl, 'TQ', SubjectRequirement::Compulsory, 'religion_quran', null, null, null, $order);
            $order += 10;
            $subjects[] = self::map($lvl, 'ETH', SubjectRequirement::Compulsory, 'religion_quran', null, null, null, $order);
            $order += 10;

            foreach ($bothCompulsory as $sub) {
                $subjects[] = self::map($lvl, $sub, SubjectRequirement::Compulsory, null, null, null, null, $order);
                $order += 10;
            }
            foreach ($lvl === 'I1' ? $part1Only : $part2Only as $sub) {
                $subjects[] = self::map($lvl, $sub, SubjectRequirement::Compulsory, null, null, null, null, $order);
                $order += 10;
            }

            foreach ($bucketSpecs as $spec) {
                $buckets[] = [
                    'level' => $lvl,
                    'bucket_code' => $spec['code'],
                    'label' => $spec['label'],
                    'label_ur' => $spec['label_ur'],
                    'min_choices' => $spec['min'],
                    'max_choices' => $spec['max'],
                    'timetable_block_label' => $spec['block'],
                ];

                foreach ($spec['subjects'] as $sub) {
                    $subjects[] = self::map($lvl, $sub, SubjectRequirement::Elective, null, $spec['code'], null, null, $order);
                    $order += 10;
                }
            }
        }

        return [
            'code' => $code,
            'name' => $name,
            'name_ur' => $nameUr,
            'track' => AcademicTrack::National,
            'is_system' => false,
            'is_active' => true,
            'levels' => $levels,
            'buckets' => $buckets,
            'subjects' => $subjects,
        ];
    }

    /**
     * D06A A.5.1 + Owner Decisions B, C, D.
     *
     * @return array<string, mixed>
     */
    private static function oLevelGroup(): array
    {
        $levels = ['O1', 'O2', 'O3'];
        $twoPaper = Subjects::twoPaperComponents();
        $scienceOL = Subjects::threeComponentPractical();
        $buckets = [];
        $subjects = [];

        foreach ($levels as $lvl) {
            $order = 10;
            $subjects[] = self::map($lvl, 'ENGL', SubjectRequirement::Compulsory, null, null, $twoPaper, null, $order);
            $order += 10;
            $subjects[] = self::map($lvl, 'MTH', SubjectRequirement::Compulsory, null, null, $twoPaper, null, $order);
            $order += 10;
            $subjects[] = self::map($lvl, 'URD1', SubjectRequirement::Compulsory, 'urdu_choice', null, $twoPaper, null, $order);
            $order += 10;
            $subjects[] = self::map($lvl, 'URD2', SubjectRequirement::Compulsory, 'urdu_choice', null, $twoPaper, null, $order);
            $order += 10;
            $subjects[] = self::map($lvl, 'ISL', SubjectRequirement::Compulsory, 'religion_ol', null, $twoPaper, null, $order);
            $order += 10;
            $subjects[] = self::map($lvl, 'PST', SubjectRequirement::Compulsory, 'pst_ol', null, $twoPaper, null, $order);
            $order += 10;

            $blocks = [
                [
                    'code' => 'block_a',
                    'label' => 'Option Block A',
                    'label_ur' => 'آپشن بلاک اے',
                    'block' => 'Block A',
                    'subjects' => [
                        'PHY' => $scienceOL,
                        'ACC' => $twoPaper,
                        'SOC' => $twoPaper,
                    ],
                ],
                [
                    'code' => 'block_b',
                    'label' => 'Option Block B',
                    'label_ur' => 'آپشن بلاک بی',
                    'block' => 'Block B',
                    'subjects' => [
                        'CHE' => $scienceOL,
                        'ECO' => $twoPaper,
                        'COMM' => $twoPaper,
                    ],
                ],
                [
                    'code' => 'block_c',
                    'label' => 'Option Block C',
                    'label_ur' => 'آپشن بلاک سی',
                    'block' => 'Block C',
                    'subjects' => [
                        'BIO' => $scienceOL,
                        'CS' => $twoPaper,
                        'BST' => $twoPaper,
                    ],
                ],
            ];

            foreach ($blocks as $block) {
                $buckets[] = [
                    'level' => $lvl,
                    'bucket_code' => $block['code'],
                    'label' => $block['label'],
                    'label_ur' => $block['label_ur'],
                    'min_choices' => 1,
                    'max_choices' => 1,
                    'timetable_block_label' => $block['block'],
                ];

                foreach ($block['subjects'] as $subCode => $comps) {
                    $subjects[] = self::map($lvl, $subCode, SubjectRequirement::Elective, null, $block['code'], $comps, null, $order);
                    $order += 10;
                }
            }
        }

        return [
            'code' => 'OLVL',
            'name' => 'O Level',
            'name_ur' => 'او لیول',
            'track' => AcademicTrack::Cambridge,
            'is_system' => false,
            'is_active' => true,
            'levels' => $levels,
            'buckets' => $buckets,
            'subjects' => $subjects,
        ];
    }

    /**
     * D06A A.5.2 + Owner Decision F.
     *
     * @return list<array<string, mixed>>
     */
    private static function aLevelGroups(): array
    {
        return [
            self::aLevelGroup('AL_PM', 'A Level Pre-Medical', 'اے لیول پری میڈیکل', ['BIO', 'CHE', 'PHY'], []),
            self::aLevelGroup('AL_PE', 'A Level Pre-Engineering', 'اے لیول پری انجینئرنگ', ['MTH', 'PHY', 'CHE'], []),
            self::aLevelGroup('AL_CS', 'A Level Computer Science', 'اے لیول کمپیوٹر سائنس', ['CS', 'MTH'], [
                ['code' => 'al_cs_choice', 'label' => 'Third A Level subject', 'label_ur' => 'تیسرا اے لیول مضمون', 'min' => 1, 'max' => 1, 'block' => 'Block A', 'subjects' => ['PHY', 'FMTH']],
            ]),
            self::aLevelGroup('AL_BUS', 'A Level Business', 'اے لیول بزنس', [], [
                ['code' => 'al_bus_core', 'label' => 'Core business subjects', 'label_ur' => 'بنیادی بزنس مضامین', 'min' => 2, 'max' => 3, 'block' => null, 'subjects' => ['BUS', 'ACC', 'ECO']],
                ['code' => 'al_bus_option', 'label' => 'Additional option', 'label_ur' => 'اضافی اختیاری مضمون', 'min' => 1, 'max' => 1, 'block' => 'Block B', 'subjects' => ['MTH', 'SOC', 'PSY', 'LAW', 'IT']],
            ]),
            self::aLevelGroup('AL_GEN', 'A Level General', 'اے لیول جنرل', [], [
                ['code' => 'al_gen_options', 'label' => 'A Level subjects', 'label_ur' => 'اے لیول مضامین', 'min' => 3, 'max' => 4, 'block' => 'Block A', 'subjects' => ['MTH', 'PHY', 'CHE', 'BIO', 'CS', 'ACC', 'ECO', 'BUS', 'SOC', 'PSY', 'LAW', 'IT', 'FMTH', 'URDA']],
            ]),
        ];
    }

    /**
     * @param  list<string>  $compulsoryCodes
     * @param  list<array{code: string, label: string, label_ur: string, min: int, max: int, block: string|null, subjects: list<string>}>  $bucketSpecs
     * @return array<string, mixed>
     */
    private static function aLevelGroup(
        string $code,
        string $name,
        string $nameUr,
        array $compulsoryCodes,
        array $bucketSpecs,
    ): array {
        $levels = ['AS', 'A2'];
        $buckets = [];
        $subjects = [];

        foreach ($levels as $lvl) {
            $order = 10;
            foreach ($compulsoryCodes as $sub) {
                $subjects[] = self::map($lvl, $sub, SubjectRequirement::Compulsory, null, null, self::aLevelComponents($sub), TargetQualification::ALevel, $order);
                $order += 10;
            }

            foreach ($bucketSpecs as $spec) {
                $buckets[] = [
                    'level' => $lvl,
                    'bucket_code' => $spec['code'],
                    'label' => $spec['label'],
                    'label_ur' => $spec['label_ur'],
                    'min_choices' => $spec['min'],
                    'max_choices' => $spec['max'],
                    'timetable_block_label' => $spec['block'],
                ];

                foreach ($spec['subjects'] as $sub) {
                    $subjects[] = self::map($lvl, $sub, SubjectRequirement::Elective, null, $spec['code'], self::aLevelComponents($sub), TargetQualification::ALevel, $order);
                    $order += 10;
                }
            }

            // Decision F: EGP is an optional AS subject in every A Level group (min 0, max 1, as_only).
            if ($lvl === 'AS') {
                $buckets[] = [
                    'level' => 'AS',
                    'bucket_code' => 'egp_optional',
                    'label' => 'Optional AS subject',
                    'label_ur' => 'اختیاری اے ایس مضمون',
                    'min_choices' => 0,
                    'max_choices' => 1,
                    'timetable_block_label' => null,
                ];
                $subjects[] = self::map('AS', 'EGP', SubjectRequirement::Elective, null, 'egp_optional', Subjects::twoPaperComponents(), TargetQualification::AsOnly, $order);
            }
        }

        return [
            'code' => $code,
            'name' => $name,
            'name_ur' => $nameUr,
            'track' => AcademicTrack::Cambridge,
            'is_system' => false,
            'is_active' => true,
            'levels' => $levels,
            'buckets' => $buckets,
            'subjects' => $subjects,
        ];
    }

    /**
     * @return list<array{code: string, name: string, max: int}>
     */
    private static function aLevelComponents(string $code): array
    {
        if (in_array($code, ['PHY', 'CHE', 'BIO'], true)) {
            return Subjects::aLevelScienceComponents();
        }

        return Subjects::fourPaperComponents();
    }

    /**
     * @param  list<array{code: string, name: string, max: int}>|null  $components
     * @return array{
     *     level: string,
     *     subject_code: string,
     *     requirement: SubjectRequirement,
     *     alternative_set: string|null,
     *     elective_bucket: string|null,
     *     default_periods_per_week: int,
     *     default_components: list<array{code: string, name: string, max: int}>|null,
     *     default_qualification: TargetQualification|null,
     *     sort_order: int
     * }
     */
    private static function map(
        string $level,
        string $subjectCode,
        SubjectRequirement $requirement,
        ?string $alternativeSet,
        ?string $electiveBucket,
        ?array $components,
        ?TargetQualification $qualification,
        int $sortOrder,
    ): array {
        return [
            'level' => $level,
            'subject_code' => $subjectCode,
            'requirement' => $requirement,
            'alternative_set' => $alternativeSet,
            'elective_bucket' => $electiveBucket,
            'default_periods_per_week' => Subjects::defaultPeriods($subjectCode),
            'default_components' => $components,
            'default_qualification' => $qualification,
            'sort_order' => $sortOrder,
        ];
    }
}
