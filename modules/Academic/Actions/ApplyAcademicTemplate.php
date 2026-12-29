<?php

declare(strict_types=1);

namespace Modules\Academic\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Data\TemplateApplyResultData;
use Modules\Academic\Definitions\Templates\CambridgeLevels;
use Modules\Academic\Definitions\Templates\Progressions;
use Modules\Academic\Definitions\Templates\StudyGroups;
use Modules\Academic\Definitions\Templates\Subjects;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\EducationLevelProgression;
use Modules\Academic\Models\StudyGroup;
use Modules\Academic\Models\StudyGroupElectiveBucket;
use Modules\Academic\Models\StudyGroupLevel;
use Modules\Academic\Models\StudyGroupSubject;
use Modules\Academic\Models\Subject;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Contracts\TranslationOverrideWriter;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Tenancy\Tenancy;
use Modules\Organization\Enums\InstitutionCurriculum;
use Modules\Organization\Models\Institution;

/**
 * Seeds an institution's academic ladder, progressions, study groups, elective buckets,
 * subjects, and group-subject mappings from the D06 / D06A templates.
 * Idempotent by code; never overwrites existing records edited by the organization (DEC-65).
 */
final class ApplyAcademicTemplate
{
    public function __construct(
        private readonly AuditRecorder $audit,
        private readonly TranslationOverrideWriter $translationOverrides,
    ) {}

    public function execute(
        Institution $institution,
        ?InstitutionCurriculum $curriculum = null,
        ?int $actorUserId = null,
    ): TemplateApplyResultData {
        $organizationId = Tenancy::current()->requireOrganization();
        $resolvedCurriculum = $curriculum ?? $institution->curriculum;
        $userId = $actorUserId ?? Tenancy::current()->userId;

        return DB::transaction(function () use ($institution, $resolvedCurriculum, $userId, $organizationId): TemplateApplyResultData {
            $levelsCreated = 0;
            $progressionsCreated = 0;
            $groupsCreated = 0;
            $groupLevelsCreated = 0;
            $bucketsCreated = 0;
            $subjectsCreated = 0;
            $mappingsCreated = 0;

            /** @var array<string, EducationLevel> $levelMap */
            $levelMap = [];
            /** @var array<string, Subject> $subjectMap */
            $subjectMap = [];

            EducationLevel::withoutAuditing(function () use (
                $institution,
                $resolvedCurriculum,
                $userId,
                &$levelsCreated,
                &$levelMap,
            ): void {
                $existingLevels = EducationLevel::query()
                    ->withTrashed()
                    ->where('institution_id', $institution->id)
                    ->get();

                foreach ($existingLevels as $existing) {
                    $levelMap[$existing->code] = $existing;
                }

                foreach (CambridgeLevels::forCurriculumAndType($resolvedCurriculum, $institution->type) as $spec) {
                    if (isset($levelMap[$spec['code']])) {
                        continue;
                    }

                    /** @var EducationLevel $created */
                    $created = EducationLevel::query()->create([
                        'institution_id' => $institution->id,
                        'code' => $spec['code'],
                        'name' => $spec['name'],
                        'name_ur' => $spec['name_ur'],
                        'display_order' => $spec['display_order'],
                        'stage' => $spec['stage'],
                        'track' => $spec['track'],
                        'grade_equivalent' => $spec['grade_equivalent'],
                        'is_external_exam_level' => $spec['is_external_exam_level'],
                        'has_board_assessment' => $spec['has_board_assessment'],
                        'student_login_default' => $spec['student_login_default'],
                        'is_active' => $spec['is_active'],
                        'created_by' => $userId,
                        'updated_by' => $userId,
                    ]);

                    $levelMap[$spec['code']] = $created;
                    $levelsCreated++;
                }
            });

            EducationLevelProgression::withoutAuditing(function () use (
                $levelMap,
                $userId,
                &$progressionsCreated,
            ): void {
                foreach (Progressions::all() as $spec) {
                    $from = $levelMap[$spec['from']] ?? null;
                    $to = $levelMap[$spec['to']] ?? null;

                    if ($from === null || $to === null) {
                        continue;
                    }

                    $exists = EducationLevelProgression::query()
                        ->where('from_level_id', $from->id)
                        ->where('to_level_id', $to->id)
                        ->exists();

                    if ($exists) {
                        continue;
                    }

                    $hasDefault = $spec['is_default'] && EducationLevelProgression::query()
                        ->where('from_level_id', $from->id)
                        ->where('track', $spec['track']->value)
                        ->where('is_default', true)
                        ->exists();

                    EducationLevelProgression::query()->create([
                        'from_level_id' => $from->id,
                        'to_level_id' => $to->id,
                        'track' => $spec['track'],
                        'is_default' => $spec['is_default'] && ! $hasDefault,
                        'created_by' => $userId,
                        'updated_by' => $userId,
                    ]);
                    $progressionsCreated++;
                }
            });

            Subject::withoutAuditing(function () use (
                $institution,
                $resolvedCurriculum,
                $userId,
                &$subjectsCreated,
                &$subjectMap,
            ): void {
                $existingSubjects = Subject::query()
                    ->withTrashed()
                    ->where('institution_id', $institution->id)
                    ->get();

                foreach ($existingSubjects as $existing) {
                    $subjectMap[$existing->code] = $existing;
                }

                foreach (Subjects::all($resolvedCurriculum) as $spec) {
                    if (isset($subjectMap[$spec['code']])) {
                        continue;
                    }

                    /** @var Subject $created */
                    $created = Subject::query()->create([
                        'institution_id' => $institution->id,
                        'code' => $spec['code'],
                        'name' => $spec['name'],
                        'name_ur' => $spec['name_ur'],
                        'type' => $spec['type'],
                        'default_components' => $spec['default_components'],
                        'is_board_subject' => $spec['is_board_subject'],
                        'department_id' => null,
                        'color' => null,
                        'is_active' => true,
                        'created_by' => $userId,
                        'updated_by' => $userId,
                    ]);

                    $subjectMap[$spec['code']] = $created;
                    $subjectsCreated++;
                }
            });

            StudyGroup::withoutAuditing(function () use (
                $institution,
                $resolvedCurriculum,
                $userId,
                $levelMap,
                $subjectMap,
                &$groupsCreated,
                &$groupLevelsCreated,
                &$bucketsCreated,
                &$mappingsCreated,
            ): void {
                $existingGroups = StudyGroup::query()
                    ->withTrashed()
                    ->where('institution_id', $institution->id)
                    ->get()
                    ->keyBy('code');

                foreach (StudyGroups::forCurriculum($resolvedCurriculum) as $groupSpec) {
                    $applicableLevels = [];
                    foreach ($groupSpec['levels'] as $levelCode) {
                        if (isset($levelMap[$levelCode])) {
                            $applicableLevels[$levelCode] = $levelMap[$levelCode];
                        }
                    }

                    // Decision E: seed a study group only when the institution has at least one of its levels; GEN is always seeded.
                    if ($groupSpec['code'] !== 'GEN' && $applicableLevels === []) {
                        continue;
                    }

                    /** @var StudyGroup|null $group */
                    $group = $existingGroups->get($groupSpec['code']);
                    if ($group === null) {
                        $shortNames = StudyGroups::shortNamesForCode($groupSpec['code']);

                        /** @var StudyGroup $group */
                        $group = StudyGroup::query()->create([
                            'institution_id' => $institution->id,
                            'code' => $groupSpec['code'],
                            'name' => $groupSpec['name'],
                            'name_ur' => $groupSpec['name_ur'],
                            'short_name' => $shortNames[0],
                            'short_name_ur' => $shortNames[1],
                            'track' => $groupSpec['track'],
                            'is_system' => $groupSpec['is_system'],
                            'is_active' => $groupSpec['is_active'],
                            'created_by' => $userId,
                            'updated_by' => $userId,
                        ]);
                        $existingGroups->put($groupSpec['code'], $group);
                        $groupsCreated++;
                    }

                    StudyGroupLevel::withoutAuditing(static function () use ($group, $applicableLevels, $userId, &$groupLevelsCreated): void {
                        foreach ($applicableLevels as $level) {
                            $exists = StudyGroupLevel::query()
                                ->where('study_group_id', $group->id)
                                ->where('education_level_id', $level->id)
                                ->exists();

                            if ($exists) {
                                continue;
                            }

                            StudyGroupLevel::query()->create([
                                'study_group_id' => $group->id,
                                'education_level_id' => $level->id,
                                'created_by' => $userId,
                                'updated_by' => $userId,
                            ]);
                            $groupLevelsCreated++;
                        }
                    });

                    StudyGroupElectiveBucket::withoutAuditing(static function () use ($group, $groupSpec, $applicableLevels, $userId, &$bucketsCreated): void {
                        foreach ($groupSpec['buckets'] as $bucketSpec) {
                            $level = $applicableLevels[$bucketSpec['level']] ?? null;
                            if ($level === null) {
                                continue;
                            }

                            $exists = StudyGroupElectiveBucket::query()
                                ->where('study_group_id', $group->id)
                                ->where('education_level_id', $level->id)
                                ->where('bucket_code', $bucketSpec['bucket_code'])
                                ->exists();

                            if ($exists) {
                                continue;
                            }

                            StudyGroupElectiveBucket::query()->create([
                                'study_group_id' => $group->id,
                                'education_level_id' => $level->id,
                                'bucket_code' => $bucketSpec['bucket_code'],
                                'label' => $bucketSpec['label'],
                                'label_ur' => $bucketSpec['label_ur'],
                                'min_choices' => $bucketSpec['min_choices'],
                                'max_choices' => $bucketSpec['max_choices'],
                                'timetable_block_label' => $bucketSpec['timetable_block_label'],
                                'created_by' => $userId,
                                'updated_by' => $userId,
                            ]);
                            $bucketsCreated++;
                        }
                    });

                    StudyGroupSubject::withoutAuditing(static function () use ($group, $groupSpec, $applicableLevels, $subjectMap, $userId, &$mappingsCreated): void {
                        foreach ($groupSpec['subjects'] as $subjectSpec) {
                            $level = $applicableLevels[$subjectSpec['level']] ?? null;
                            $subject = $subjectMap[$subjectSpec['subject_code']] ?? null;
                            if ($level === null || $subject === null) {
                                continue;
                            }

                            $exists = StudyGroupSubject::query()
                                ->where('study_group_id', $group->id)
                                ->where('education_level_id', $level->id)
                                ->where('subject_id', $subject->id)
                                ->exists();

                            if ($exists) {
                                continue;
                            }

                            StudyGroupSubject::query()->create([
                                'study_group_id' => $group->id,
                                'education_level_id' => $level->id,
                                'subject_id' => $subject->id,
                                'requirement' => $subjectSpec['requirement'],
                                'alternative_set' => $subjectSpec['alternative_set'],
                                'elective_bucket' => $subjectSpec['elective_bucket'],
                                'default_periods_per_week' => $subjectSpec['default_periods_per_week'],
                                'default_components' => $subjectSpec['default_components'],
                                'default_qualification' => $subjectSpec['default_qualification'],
                                'sort_order' => $subjectSpec['sort_order'],
                                'created_by' => $userId,
                                'updated_by' => $userId,
                            ]);
                            $mappingsCreated++;
                        }
                    });
                }
            });

            $terminologyOverridden = false;
            $note = null;

            if (in_array($resolvedCurriculum, [InstitutionCurriculum::Cambridge, InstitutionCurriculum::Dual], true)) {
                $hasNationalInstitution = Institution::query()
                    ->where('id', '!=', $institution->id)
                    ->where('curriculum', InstitutionCurriculum::National->value)
                    ->where('is_active', true)
                    ->exists();

                if (! $hasNationalInstitution) {
                    $appliedAny = false;
                    if (! $this->translationOverrides->exists('en', 'terms.class')) {
                        $this->translationOverrides->set(
                            locale: 'en',
                            key: 'terms.class',
                            value: 'Grade',
                            userId: $userId,
                            reason: 'Cambridge/dual institution template terminology default',
                        );
                        $appliedAny = true;
                    }
                    if (! $this->translationOverrides->exists('ur', 'terms.class')) {
                        $this->translationOverrides->set(
                            locale: 'ur',
                            key: 'terms.class',
                            value: 'گریڈ',
                            userId: $userId,
                            reason: 'Cambridge/dual institution template terminology default',
                        );
                        $appliedAny = true;
                    }
                    $terminologyOverridden = $appliedAny;
                    $note = $appliedAny
                        ? __('academic::screens.template.terminology_applied')
                        : __('academic::screens.template.terminology_already_set');
                } else {
                    $note = __('academic::screens.template.terminology_skipped_national');
                }
            }

            $result = new TemplateApplyResultData(
                levelsCreated: $levelsCreated,
                progressionsCreated: $progressionsCreated,
                groupsCreated: $groupsCreated,
                groupLevelsCreated: $groupLevelsCreated,
                bucketsCreated: $bucketsCreated,
                subjectsCreated: $subjectsCreated,
                mappingsCreated: $mappingsCreated,
                terminologyOverridden: $terminologyOverridden,
                note: $note,
            );

            $this->audit->record(new AuditEntry(
                action: 'academic.template.applied',
                module: 'academic',
                auditableType: 'institution',
                auditableId: (int) $institution->id,
                auditableUuid: $institution->uuid,
                oldValues: null,
                newValues: [
                    'curriculum' => $resolvedCurriculum->value,
                    'institution_type' => $institution->type->value,
                    'levels_created' => $levelsCreated,
                    'progressions_created' => $progressionsCreated,
                    'groups_created' => $groupsCreated,
                    'group_levels_created' => $groupLevelsCreated,
                    'buckets_created' => $bucketsCreated,
                    'subjects_created' => $subjectsCreated,
                    'mappings_created' => $mappingsCreated,
                    'terminology_overridden' => $terminologyOverridden,
                    'note' => $note,
                ],
                reason: "Applied {$resolvedCurriculum->value} academic template",
                metadata: [
                    'organization_id' => $organizationId,
                    'user_id' => $userId,
                ],
            ));

            return $result;
        });
    }
}
