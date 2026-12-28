<?php

declare(strict_types=1);

namespace Modules\Academic\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Contracts\AcademicClassUsage;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Enums\EducationStage;
use Modules\Academic\Models\EducationLevel;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;

final class UpdateEducationLevel
{
    public function __construct(
        private readonly AuditRecorder $audit,
        private readonly AcademicClassUsage $classUsage,
    ) {}

    /**
     * @param  array{
     *     name: string,
     *     name_ur: string,
     *     display_order: int,
     *     stage: EducationStage,
     *     track: AcademicTrack,
     *     grade_equivalent?: int|null,
     *     is_external_exam_level?: bool,
     *     has_board_assessment?: bool,
     *     student_login_default?: bool,
     *     is_active?: bool
     * }  $data
     */
    public function execute(EducationLevel $level, array $data, int $actorUserId, ?string $reason = null): EducationLevel
    {
        $organizationId = Tenancy::current()->requireOrganization();

        return DB::transaction(function () use ($level, $data, $actorUserId, $organizationId, $reason): EducationLevel {
            /** @var EducationLevel $locked */
            $locked = EducationLevel::query()->whereKey($level->getKey())->lockForUpdate()->firstOrFail();

            $newActive = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $locked->is_active;
            if ($locked->is_active && ! $newActive && $this->classUsage->levelUsedByActiveSession($locked)) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.level_in_use',
                    translationKey: 'academic::errors.level_in_use',
                    context: ['code' => $locked->code],
                );
            }

            $old = [
                'name' => $locked->name,
                'name_ur' => $locked->name_ur,
                'display_order' => $locked->display_order,
                'stage' => $locked->stage->value,
                'track' => $locked->track->value,
                'grade_equivalent' => $locked->grade_equivalent,
                'is_external_exam_level' => $locked->is_external_exam_level,
                'has_board_assessment' => $locked->has_board_assessment,
                'student_login_default' => $locked->student_login_default,
                'is_active' => $locked->is_active,
            ];

            EducationLevel::withoutAuditing(static function () use ($locked, $data, $newActive, $actorUserId): void {
                $locked->fill([
                    'name' => trim($data['name']),
                    'name_ur' => trim($data['name_ur']),
                    'display_order' => (int) $data['display_order'],
                    'stage' => $data['stage'],
                    'track' => $data['track'],
                    'grade_equivalent' => $data['grade_equivalent'] ?? null,
                    'is_external_exam_level' => (bool) ($data['is_external_exam_level'] ?? false),
                    'has_board_assessment' => (bool) ($data['has_board_assessment'] ?? false),
                    'student_login_default' => (bool) ($data['student_login_default'] ?? false),
                    'is_active' => $newActive,
                    'updated_by' => $actorUserId,
                ])->save();
            });

            $this->audit->record(new AuditEntry(
                action: 'academic.education_level.updated',
                module: 'academic',
                auditableType: 'education_level',
                auditableId: (int) $locked->id,
                auditableUuid: $locked->uuid,
                oldValues: $old,
                newValues: [
                    'name' => $locked->name,
                    'name_ur' => $locked->name_ur,
                    'display_order' => $locked->display_order,
                    'stage' => $locked->stage->value,
                    'track' => $locked->track->value,
                    'grade_equivalent' => $locked->grade_equivalent,
                    'is_external_exam_level' => $locked->is_external_exam_level,
                    'has_board_assessment' => $locked->has_board_assessment,
                    'student_login_default' => $locked->student_login_default,
                    'is_active' => $locked->is_active,
                ],
                reason: $reason,
                metadata: ['organization_id' => $organizationId, 'user_id' => $actorUserId],
            ));

            return $locked;
        });
    }
}
