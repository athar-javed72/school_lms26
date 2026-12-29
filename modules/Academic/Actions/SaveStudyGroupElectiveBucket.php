<?php

declare(strict_types=1);

namespace Modules\Academic\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\StudyGroup;
use Modules\Academic\Models\StudyGroupElectiveBucket;
use Modules\Academic\Models\StudyGroupLevel;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;

final class SaveStudyGroupElectiveBucket
{
    public function __construct(
        private readonly AuditRecorder $audit,
    ) {}

    /**
     * @param  array{
     *     bucket_code: string,
     *     label: string,
     *     label_ur?: string|null,
     *     min_choices: int,
     *     max_choices: int,
     *     timetable_block_label?: string|null
     * }  $data
     */
    public function execute(
        StudyGroup $group,
        EducationLevel $level,
        array $data,
        int $actorUserId,
    ): StudyGroupElectiveBucket {
        $organizationId = Tenancy::current()->requireOrganization();

        if ((int) $group->institution_id !== (int) $level->institution_id) {
            throw new DomainRuleViolation(
                errorCode: 'academic.cross_institution_mismatch',
                translationKey: 'academic::errors.cross_institution_mismatch',
            );
        }

        $min = (int) $data['min_choices'];
        $max = (int) $data['max_choices'];
        if ($min < 0 || $max < $min) {
            throw new DomainRuleViolation(
                errorCode: 'academic.invalid_bucket_choices',
                translationKey: 'academic::errors.invalid_bucket_choices',
            );
        }

        $bucketCode = Str::snake(trim($data['bucket_code']));
        if ($bucketCode === '' || strlen($bucketCode) > 40) {
            throw new DomainRuleViolation(
                errorCode: 'academic.invalid_bucket_code',
                translationKey: 'academic::errors.invalid_bucket_code',
            );
        }

        return DB::transaction(function () use ($group, $level, $data, $bucketCode, $min, $max, $actorUserId, $organizationId): StudyGroupElectiveBucket {
            $attached = StudyGroupLevel::query()
                ->where('study_group_id', $group->id)
                ->where('education_level_id', $level->id)
                ->exists();

            if (! $attached) {
                StudyGroupLevel::withoutAuditing(static fn () => StudyGroupLevel::query()->create([
                    'study_group_id' => $group->id,
                    'education_level_id' => $level->id,
                    'created_by' => $actorUserId,
                    'updated_by' => $actorUserId,
                ]));
            }

            /** @var StudyGroupElectiveBucket|null $existing */
            $existing = StudyGroupElectiveBucket::query()
                ->where('study_group_id', $group->id)
                ->where('education_level_id', $level->id)
                ->where('bucket_code', $bucketCode)
                ->lockForUpdate()
                ->first();

            $old = $existing !== null ? [
                'label' => $existing->label,
                'label_ur' => $existing->label_ur,
                'min_choices' => $existing->min_choices,
                'max_choices' => $existing->max_choices,
                'timetable_block_label' => $existing->timetable_block_label,
            ] : null;

            $labelUr = isset($data['label_ur']) && trim($data['label_ur']) !== '' ? trim($data['label_ur']) : null;
            $blockLabel = isset($data['timetable_block_label']) && trim($data['timetable_block_label']) !== ''
                ? trim($data['timetable_block_label'])
                : null;

            /** @var StudyGroupElectiveBucket $bucket */
            $bucket = StudyGroupElectiveBucket::withoutAuditing(static function () use ($existing, $group, $level, $bucketCode, $data, $labelUr, $min, $max, $blockLabel, $actorUserId): StudyGroupElectiveBucket {
                if ($existing !== null) {
                    $existing->fill([
                        'label' => trim($data['label']),
                        'label_ur' => $labelUr,
                        'min_choices' => $min,
                        'max_choices' => $max,
                        'timetable_block_label' => $blockLabel,
                        'updated_by' => $actorUserId,
                    ])->save();

                    return $existing;
                }

                return StudyGroupElectiveBucket::query()->create([
                    'study_group_id' => $group->id,
                    'education_level_id' => $level->id,
                    'bucket_code' => $bucketCode,
                    'label' => trim($data['label']),
                    'label_ur' => $labelUr,
                    'min_choices' => $min,
                    'max_choices' => $max,
                    'timetable_block_label' => $blockLabel,
                    'created_by' => $actorUserId,
                    'updated_by' => $actorUserId,
                ]);
            });

            $this->audit->record(new AuditEntry(
                action: $existing !== null ? 'academic.elective_bucket.updated' : 'academic.elective_bucket.created',
                module: 'academic',
                auditableType: 'study_group',
                auditableId: (int) $group->id,
                auditableUuid: $group->uuid,
                oldValues: $old,
                newValues: [
                    'level_code' => $level->code,
                    'bucket_code' => $bucket->bucket_code,
                    'label' => $bucket->label,
                    'label_ur' => $bucket->label_ur,
                    'min_choices' => $bucket->min_choices,
                    'max_choices' => $bucket->max_choices,
                    'timetable_block_label' => $bucket->timetable_block_label,
                ],
                reason: null,
                metadata: ['organization_id' => $organizationId, 'user_id' => $actorUserId],
            ));

            return $bucket;
        });
    }
}
