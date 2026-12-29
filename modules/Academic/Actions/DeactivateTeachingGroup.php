<?php

declare(strict_types=1);

namespace Modules\Academic\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Contracts\SessionStateGuard;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\TeachingGroup;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Tenancy\Tenancy;

final class DeactivateTeachingGroup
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
            $this->sessionState->assertCanEdit($session);

            if (! $locked->is_active) {
                return $locked;
            }

            TeachingGroup::withoutAuditing(static function () use ($locked, $actorUserId): void {
                $locked->is_active = false;
                $locked->updated_by = $actorUserId;
                $locked->save();
            });

            $this->audit->record(new AuditEntry(
                action: 'academic.teaching_group.deactivated',
                module: 'academic',
                auditableType: 'teaching_group',
                auditableId: (int) $locked->id,
                auditableUuid: $locked->uuid,
                oldValues: ['is_active' => true],
                newValues: ['is_active' => false],
                reason: $reason,
                metadata: ['organization_id' => $organizationId, 'user_id' => $actorUserId],
            ));

            return $locked;
        });
    }
}
