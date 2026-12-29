<?php

declare(strict_types=1);

namespace Modules\Academic\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Contracts\SessionStateGuard;
use Modules\Academic\Models\AcademicClass;
use Modules\Academic\Models\AcademicSession;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Tenancy\Tenancy;

final class ReactivateAcademicClass
{
    public function __construct(
        private readonly AuditRecorder $audit,
        private readonly SessionStateGuard $sessionState,
    ) {}

    /**
     * Owner Decision A: reactivates only the class itself; children stay inactive.
     */
    public function execute(AcademicClass $class, int $actorUserId, ?string $reason = null): AcademicClass
    {
        $organizationId = Tenancy::current()->requireOrganization();

        return DB::transaction(function () use ($class, $actorUserId, $organizationId, $reason): AcademicClass {
            /** @var AcademicClass $locked */
            $locked = AcademicClass::query()->whereKey($class->getKey())->lockForUpdate()->firstOrFail();
            /** @var AcademicSession $session */
            $session = AcademicSession::query()->whereKey($locked->academic_session_id)->firstOrFail();
            $this->sessionState->assertCanCreateOrReactivate($session);

            if ($locked->is_active) {
                return $locked;
            }

            AcademicClass::withoutAuditing(static function () use ($locked, $actorUserId): void {
                $locked->is_active = true;
                $locked->updated_by = $actorUserId;
                $locked->save();
            });

            $this->audit->record(new AuditEntry(
                action: 'academic.class.reactivated',
                module: 'academic',
                auditableType: 'academic_class',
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
