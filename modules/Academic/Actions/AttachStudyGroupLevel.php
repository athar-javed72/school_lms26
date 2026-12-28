<?php

declare(strict_types=1);

namespace Modules\Academic\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\StudyGroup;
use Modules\Academic\Models\StudyGroupLevel;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;

final class AttachStudyGroupLevel
{
    public function __construct(
        private readonly AuditRecorder $audit,
    ) {}

    public function execute(StudyGroup $group, EducationLevel $level, int $actorUserId): StudyGroupLevel
    {
        $organizationId = Tenancy::current()->requireOrganization();

        if ((int) $group->institution_id !== (int) $level->institution_id) {
            throw new DomainRuleViolation(
                errorCode: 'academic.cross_institution_mismatch',
                translationKey: 'academic::errors.cross_institution_mismatch',
            );
        }

        return DB::transaction(function () use ($group, $level, $actorUserId, $organizationId): StudyGroupLevel {
            /** @var StudyGroupLevel|null $existing */
            $existing = StudyGroupLevel::query()
                ->where('study_group_id', $group->id)
                ->where('education_level_id', $level->id)
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            /** @var StudyGroupLevel $attached */
            $attached = StudyGroupLevel::withoutAuditing(static fn (): StudyGroupLevel => StudyGroupLevel::query()->create([
                'study_group_id' => $group->id,
                'education_level_id' => $level->id,
                'created_by' => $actorUserId,
                'updated_by' => $actorUserId,
            ]));

            $this->audit->record(new AuditEntry(
                action: 'academic.study_group_level.attached',
                module: 'academic',
                auditableType: 'study_group',
                auditableId: (int) $group->id,
                auditableUuid: $group->uuid,
                oldValues: null,
                newValues: ['level_code' => $level->code, 'group_code' => $group->code],
                reason: null,
                metadata: ['organization_id' => $organizationId, 'user_id' => $actorUserId],
            ));

            return $attached;
        });
    }
}
