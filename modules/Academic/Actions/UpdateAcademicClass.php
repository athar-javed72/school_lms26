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

final class UpdateAcademicClass
{
    public function __construct(
        private readonly AuditRecorder $audit,
        private readonly SessionStateGuard $sessionState,
    ) {}

    /**
     * @param  array{name: string, name_ur: string, display_order?: int|null}  $data
     */
    public function execute(
        AcademicClass $class,
        array $data,
        int $actorUserId,
        ?string $reason = null,
    ): AcademicClass {
        $organizationId = Tenancy::current()->requireOrganization();

        return DB::transaction(function () use ($class, $data, $actorUserId, $organizationId, $reason): AcademicClass {
            /** @var AcademicClass $locked */
            $locked = AcademicClass::query()->whereKey($class->getKey())->lockForUpdate()->firstOrFail();
            /** @var AcademicSession $session */
            $session = AcademicSession::query()->whereKey($locked->academic_session_id)->firstOrFail();
            $this->sessionState->assertCanEdit($session);

            $old = [
                'name' => $locked->name,
                'name_ur' => $locked->name_ur,
                'display_order' => $locked->display_order,
            ];

            AcademicClass::withoutAuditing(static function () use ($locked, $data, $actorUserId): void {
                $locked->name = mb_substr(trim($data['name']), 0, 100);
                $locked->name_ur = mb_substr(trim($data['name_ur']), 0, 100);
                if (array_key_exists('display_order', $data) && is_int($data['display_order'])) {
                    $locked->display_order = max(0, $data['display_order']);
                }
                $locked->updated_by = $actorUserId;
                $locked->save();
            });

            $this->audit->record(new AuditEntry(
                action: 'academic.class.updated',
                module: 'academic',
                auditableType: 'academic_class',
                auditableId: (int) $locked->id,
                auditableUuid: $locked->uuid,
                oldValues: $old,
                newValues: [
                    'name' => $locked->name,
                    'name_ur' => $locked->name_ur,
                    'display_order' => $locked->display_order,
                ],
                reason: $reason,
                metadata: ['organization_id' => $organizationId, 'user_id' => $actorUserId],
            ));

            return $locked;
        });
    }
}
