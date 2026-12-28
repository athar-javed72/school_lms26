<?php

declare(strict_types=1);

namespace Modules\Academic\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Enums\SubjectRequirement;
use Modules\Academic\Enums\TargetQualification;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\StudyGroup;
use Modules\Academic\Models\StudyGroupElectiveBucket;
use Modules\Academic\Models\StudyGroupLevel;
use Modules\Academic\Models\StudyGroupSubject;
use Modules\Academic\Models\Subject;
use Modules\Academic\Services\SubjectComponentsValidator;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;

final class SaveStudyGroupSubject
{
    public function __construct(
        private readonly AuditRecorder $audit,
        private readonly SubjectComponentsValidator $componentsValidator,
    ) {}

    /**
     * @param  array{
     *     requirement: SubjectRequirement,
     *     alternative_set?: string|null,
     *     elective_bucket?: string|null,
     *     default_periods_per_week: int,
     *     default_components?: mixed,
     *     default_qualification?: TargetQualification|null,
     *     sort_order?: int
     * }  $data
     */
    public function execute(
        StudyGroup $group,
        EducationLevel $level,
        Subject $subject,
        array $data,
        int $actorUserId,
    ): StudyGroupSubject {
        $organizationId = Tenancy::current()->requireOrganization();

        if ((int) $group->institution_id !== (int) $level->institution_id
            || (int) $group->institution_id !== (int) $subject->institution_id) {
            throw new DomainRuleViolation(
                errorCode: 'academic.cross_institution_mismatch',
                translationKey: 'academic::errors.cross_institution_mismatch',
            );
        }

        $components = null;
        if (array_key_exists('default_components', $data) && $data['default_components'] !== null && $data['default_components'] !== '') {
            $components = $this->componentsValidator->validate($data['default_components']);
        }

        $altSet = isset($data['alternative_set']) && trim($data['alternative_set']) !== ''
            ? trim($data['alternative_set'])
            : null;
        $bucketCode = isset($data['elective_bucket']) && trim($data['elective_bucket']) !== ''
            ? trim($data['elective_bucket'])
            : null;

        return DB::transaction(function () use ($group, $level, $subject, $data, $components, $altSet, $bucketCode, $actorUserId, $organizationId): StudyGroupSubject {
            if ($bucketCode !== null) {
                $bucketExists = StudyGroupElectiveBucket::query()
                    ->where('study_group_id', $group->id)
                    ->where('education_level_id', $level->id)
                    ->where('bucket_code', $bucketCode)
                    ->exists();

                if (! $bucketExists) {
                    throw new DomainRuleViolation(
                        errorCode: 'academic.bucket_not_found',
                        translationKey: 'academic::errors.bucket_not_found',
                        context: ['bucket' => $bucketCode],
                    );
                }
            }

            $levelAttached = StudyGroupLevel::query()
                ->where('study_group_id', $group->id)
                ->where('education_level_id', $level->id)
                ->exists();

            if (! $levelAttached) {
                StudyGroupLevel::withoutAuditing(static fn () => StudyGroupLevel::query()->create([
                    'study_group_id' => $group->id,
                    'education_level_id' => $level->id,
                    'created_by' => $actorUserId,
                    'updated_by' => $actorUserId,
                ]));
            }

            /** @var StudyGroupSubject|null $existing */
            $existing = StudyGroupSubject::query()
                ->where('study_group_id', $group->id)
                ->where('education_level_id', $level->id)
                ->where('subject_id', $subject->id)
                ->lockForUpdate()
                ->first();

            $old = $existing !== null ? [
                'requirement' => $existing->requirement->value,
                'alternative_set' => $existing->alternative_set,
                'elective_bucket' => $existing->elective_bucket,
                'default_periods_per_week' => $existing->default_periods_per_week,
                'default_qualification' => $existing->default_qualification?->value,
            ] : null;

            $periods = max(1, min(40, (int) $data['default_periods_per_week']));
            $sortOrder = (int) ($data['sort_order'] ?? ($existing->sort_order ?? 100));

            /** @var StudyGroupSubject $mapping */
            $mapping = StudyGroupSubject::withoutAuditing(static function () use ($existing, $group, $level, $subject, $data, $altSet, $bucketCode, $periods, $components, $sortOrder, $actorUserId): StudyGroupSubject {
                if ($existing !== null) {
                    $existing->fill([
                        'requirement' => $data['requirement'],
                        'alternative_set' => $altSet,
                        'elective_bucket' => $bucketCode,
                        'default_periods_per_week' => $periods,
                        'default_components' => $components,
                        'default_qualification' => $data['default_qualification'] ?? null,
                        'sort_order' => $sortOrder,
                        'updated_by' => $actorUserId,
                    ])->save();

                    return $existing;
                }

                return StudyGroupSubject::query()->create([
                    'study_group_id' => $group->id,
                    'education_level_id' => $level->id,
                    'subject_id' => $subject->id,
                    'requirement' => $data['requirement'],
                    'alternative_set' => $altSet,
                    'elective_bucket' => $bucketCode,
                    'default_periods_per_week' => $periods,
                    'default_components' => $components,
                    'default_qualification' => $data['default_qualification'] ?? null,
                    'sort_order' => $sortOrder,
                    'created_by' => $actorUserId,
                    'updated_by' => $actorUserId,
                ]);
            });

            $this->audit->record(new AuditEntry(
                action: $existing !== null ? 'academic.study_group_subject.updated' : 'academic.study_group_subject.created',
                module: 'academic',
                auditableType: 'study_group',
                auditableId: (int) $group->id,
                auditableUuid: $group->uuid,
                oldValues: $old,
                newValues: [
                    'level_code' => $level->code,
                    'subject_code' => $subject->code,
                    'requirement' => $mapping->requirement->value,
                    'alternative_set' => $mapping->alternative_set,
                    'elective_bucket' => $mapping->elective_bucket,
                    'default_periods_per_week' => $mapping->default_periods_per_week,
                    'default_qualification' => $mapping->default_qualification?->value,
                ],
                reason: null,
                metadata: ['organization_id' => $organizationId, 'user_id' => $actorUserId],
            ));

            return $mapping;
        });
    }
}
