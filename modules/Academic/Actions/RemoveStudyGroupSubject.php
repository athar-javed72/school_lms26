<?php

declare(strict_types=1);

namespace Modules\Academic\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\StudyGroup;
use Modules\Academic\Models\StudyGroupSubject;
use Modules\Academic\Models\Subject;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Tenancy\Tenancy;

final class RemoveStudyGroupSubject
{
    public function __construct(
        private readonly AuditRecorder $audit,
    ) {}

    public function execute(StudyGroup $group, EducationLevel $level, Subject $subject, int $actorUserId): void
    {
        $organizationId = Tenancy::current()->requireOrganization();

        DB::transaction(function () use ($group, $level, $subject, $actorUserId, $organizationId): void {
            /** @var StudyGroupSubject|null $mapping */
            $mapping = StudyGroupSubject::query()
                ->where('study_group_id', $group->id)
                ->where('education_level_id', $level->id)
                ->where('subject_id', $subject->id)
                ->lockForUpdate()
                ->first();

            if ($mapping === null) {
                return;
            }

            $old = [
                'level_code' => $level->code,
                'subject_code' => $subject->code,
                'requirement' => $mapping->requirement->value,
            ];

            StudyGroupSubject::withoutAuditing(static fn () => $mapping->delete());

            $this->audit->record(new AuditEntry(
                action: 'academic.study_group_subject.removed',
                module: 'academic',
                auditableType: 'study_group',
                auditableId: (int) $group->id,
                auditableUuid: $group->uuid,
                oldValues: $old,
                newValues: null,
                reason: null,
                metadata: ['organization_id' => $organizationId, 'user_id' => $actorUserId],
            ));
        });
    }
}
