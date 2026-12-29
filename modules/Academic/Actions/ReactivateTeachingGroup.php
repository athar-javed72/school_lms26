<?php

declare(strict_types=1);

namespace Modules\Academic\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Contracts\SessionStateGuard;
use Modules\Academic\Models\AcademicClass;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\TeachingGroup;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;

final class ReactivateTeachingGroup
{
    public function __construct(
        private readonly AuditRecorder $audit,
        private readonly SessionStateGuard $sessionState,
    ) {}

    public function execute(TeachingGroup $teachingGroup, int $actorUserId, ?string $reason = null): TeachingGroup
    {
        $organizationId = Tenancy::current()->requireOrganization();

        return DB::transaction(function () use ($teachingGroup, $actorUserId, $organizationId, $reason): TeachingGroup {
            /** @var TeachingGroup $locked */
            $locked = TeachingGroup::query()->whereKey($teachingGroup->getKey())->lockForUpdate()->firstOrFail();
            /** @var AcademicSession $session */
            $session = AcademicSession::query()->whereKey($locked->academic_session_id)->firstOrFail();
            $this->sessionState->assertCanCreateOrReactivate($session);

            /** @var AcademicClass $class */
            $class = AcademicClass::query()->whereKey($locked->academic_class_id)->firstOrFail();
            if (! $class->is_active) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.class_inactive',
                    translationKey: 'academic::errors.class_inactive',
                );
            }

            if ($locked->is_active) {
                return $locked;
            }

            TeachingGroup::withoutAuditing(static function () use ($locked, $actorUserId): void {
                $locked->is_active = true;
                $locked->updated_by = $actorUserId;
                $locked->save();
            });

            $this->audit->record(new AuditEntry(
                action: 'academic.teaching_group.reactivated',
                module: 'academic',
                auditableType: 'teaching_group',
                auditableId: (int) $locked->id,
                auditableUuid: $locked->uuid,
                oldValues: ['is_active' => false],
                newValues: ['is_active' => true],
                reason: $reason,
                metadata: ['organization_id' => $organizationId, 'user_id' => $actorUserId],
            ));

            return $locked;
        });
    }
}
