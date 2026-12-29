<?php

declare(strict_types=1);

namespace Modules\Academic\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Enums\SessionStatus;
use Modules\Academic\Models\AcademicClass;
use Modules\Academic\Models\StudyGroup;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;

final class DeleteStudyGroup
{
    public function __construct(
        private readonly AuditRecorder $audit,
    ) {}

    public function execute(StudyGroup $group, int $actorUserId, ?string $reason = null): void
    {
        $organizationId = Tenancy::current()->requireOrganization();

        DB::transaction(function () use ($group, $actorUserId, $organizationId, $reason): void {
            /** @var StudyGroup $locked */
            $locked = StudyGroup::query()->whereKey($group->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->is_system) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.system_group_protected',
                    translationKey: 'academic::errors.system_group_protected',
                    context: ['code' => $locked->code],
                );
            }

            // Owner Decision H: refused while a class in a planning, active, or closing session uses this group.
            $inOpenSession = Tenancy::bypass(
                static fn (): bool => AcademicClass::query()
                    ->where('organization_id', $organizationId)
                    ->where('study_group_id', $locked->id)
                    ->whereHas('academicSession', static function ($query): void {
                        $query->whereIn('status', [
                            SessionStatus::Planning->value,
                            SessionStatus::Active->value,
                            SessionStatus::Closing->value,
                        ]);
                    })
                    ->exists(),
                'Check whether study group is referenced by an open session class (DEC-348).',
            );

            if ($inOpenSession) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.study_group_in_use',
                    translationKey: 'academic::errors.study_group_in_use',
                    context: ['code' => $locked->code],
                );
            }

            $old = [
                'code' => $locked->code,
                'name' => $locked->name,
                'is_active' => $locked->is_active,
            ];

            StudyGroup::withoutAuditing(static function () use ($locked, $actorUserId): void {
                $locked->deleted_by = $actorUserId;
                $locked->is_active = false;
                $locked->save();
                $locked->delete();
            });

            $this->audit->record(new AuditEntry(
                action: 'academic.study_group.deleted',
                module: 'academic',
                auditableType: 'study_group',
                auditableId: (int) $locked->id,
                auditableUuid: $locked->uuid,
                oldValues: $old,
                newValues: null,
                reason: $reason,
                metadata: ['organization_id' => $organizationId, 'user_id' => $actorUserId],
            ));
        });
    }
}
