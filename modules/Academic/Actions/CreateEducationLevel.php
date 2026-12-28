<?php

declare(strict_types=1);

namespace Modules\Academic\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Enums\EducationStage;
use Modules\Academic\Models\EducationLevel;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;
use Modules\Organization\Models\Institution;

final class CreateEducationLevel
{
    public function __construct(
        private readonly AuditRecorder $audit,
    ) {}

    /**
     * @param  array{
     *     code: string,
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
    public function execute(Institution $institution, array $data, int $actorUserId, ?string $reason = null): EducationLevel
    {
        $organizationId = Tenancy::current()->requireOrganization();
        $code = strtoupper(trim($data['code']));

        return DB::transaction(function () use ($institution, $data, $code, $actorUserId, $organizationId, $reason): EducationLevel {
            $exists = EducationLevel::query()
                ->withTrashed()
                ->where('institution_id', $institution->id)
                ->where('code', $code)
                ->exists();

            if ($exists) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.education_level_code_exists',
                    translationKey: 'academic::errors.education_level_code_exists',
                    context: ['code' => $code],
                );
            }

            /** @var EducationLevel $level */
            $level = EducationLevel::withoutAuditing(static fn (): EducationLevel => EducationLevel::query()->create([
                'institution_id' => $institution->id,
                'code' => $code,
                'name' => trim($data['name']),
                'name_ur' => trim($data['name_ur']),
                'display_order' => (int) $data['display_order'],
                'stage' => $data['stage'],
                'track' => $data['track'],
                'grade_equivalent' => $data['grade_equivalent'] ?? null,
                'is_external_exam_level' => (bool) ($data['is_external_exam_level'] ?? false),
                'has_board_assessment' => (bool) ($data['has_board_assessment'] ?? false),
                'student_login_default' => (bool) ($data['student_login_default'] ?? false),
                'is_active' => (bool) ($data['is_active'] ?? true),
                'created_by' => $actorUserId,
                'updated_by' => $actorUserId,
            ]));

            $this->audit->record(new AuditEntry(
                action: 'academic.education_level.created',
                module: 'academic',
                auditableType: 'education_level',
                auditableId: (int) $level->id,
                auditableUuid: $level->uuid,
                oldValues: null,
                newValues: [
                    'institution_id' => (int) $level->institution_id,
                    'code' => $level->code,
                    'name' => $level->name,
                    'name_ur' => $level->name_ur,
                    'display_order' => $level->display_order,
                    'stage' => $level->stage->value,
                    'track' => $level->track->value,
                    'is_active' => $level->is_active,
                ],
                reason: $reason,
                metadata: ['organization_id' => $organizationId, 'user_id' => $actorUserId],
            ));

            return $level;
        });
    }
}
