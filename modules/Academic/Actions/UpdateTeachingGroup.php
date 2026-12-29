<?php

declare(strict_types=1);

namespace Modules\Academic\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Contracts\SessionStateGuard;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\TeachingGroup;
use Modules\Academic\Services\AcademicCompatibilityValidator;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Room;

final class UpdateTeachingGroup
{
    public function __construct(
        private readonly AuditRecorder $audit,
        private readonly SessionStateGuard $sessionState,
        private readonly AcademicCompatibilityValidator $compatibility,
    ) {}

    /**
     * @param  array{name?: string, capacity?: int|null, room?: Room|null}  $data
     */
    public function execute(
        TeachingGroup $teachingGroup,
        array $data,
        int $actorUserId,
        ?string $reason = null,
    ): TeachingGroup {
        $organizationId = Tenancy::current()->requireOrganization();

        return DB::transaction(function () use ($teachingGroup, $data, $actorUserId, $organizationId, $reason): TeachingGroup {
            /** @var TeachingGroup $locked */
            $locked = TeachingGroup::query()->whereKey($teachingGroup->getKey())->lockForUpdate()->firstOrFail();
            /** @var AcademicSession $session */
            $session = AcademicSession::query()->whereKey($locked->academic_session_id)->firstOrFail();
            $this->sessionState->assertCanEdit($session);

            /** @var Branch $branch */
            $branch = Branch::query()->withoutGlobalScopes()
                ->where('organization_id', $organizationId)
                ->whereKey($locked->branch_id)
                ->firstOrFail();

            $old = [
                'name' => $locked->name,
                'capacity' => $locked->capacity,
                'room_id' => $locked->room_id,
            ];

            $newName = array_key_exists('name', $data) ? mb_substr(trim((string) $data['name']), 0, 60) : $locked->name;
            if ($newName === '') {
                throw new DomainRuleViolation(
                    errorCode: 'academic.teaching_group_name_required',
                    translationKey: 'academic::errors.teaching_group_name_required',
                );
            }

            if ($newName !== $locked->name) {
                $duplicate = TeachingGroup::query()
                    ->withoutGlobalScopes()
                    ->where('organization_id', $organizationId)
                    ->where('academic_class_id', $locked->academic_class_id)
                    ->where('subject_id', $locked->subject_id)
                    ->where('name', $newName)
                    ->where('id', '!=', $locked->id)
                    ->whereNull('deleted_at')
                    ->exists();

                if ($duplicate) {
                    throw new DomainRuleViolation(
                        errorCode: 'academic.teaching_group_exists',
                        translationKey: 'academic::errors.teaching_group_exists',
                        context: ['name' => $newName],
                    );
                }
            }

            $newCapacity = array_key_exists('capacity', $data) ? $data['capacity'] : $locked->capacity;
            if ($newCapacity !== null && $newCapacity < 1) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.teaching_group_invalid_capacity',
                    translationKey: 'academic::errors.teaching_group_invalid_capacity',
                );
            }

            $newRoomId = $locked->room_id;
            if (array_key_exists('room', $data)) {
                $newRoomId = $this->compatibility->validateRoom($branch, $data['room'])?->id;
            }

            TeachingGroup::withoutAuditing(static function () use ($locked, $newName, $newCapacity, $newRoomId, $actorUserId): void {
                $locked->name = $newName;
                $locked->capacity = $newCapacity;
                $locked->room_id = $newRoomId;
                $locked->updated_by = $actorUserId;
                $locked->save();
            });

            $this->audit->record(new AuditEntry(
                action: 'academic.teaching_group.updated',
                module: 'academic',
                auditableType: 'teaching_group',
                auditableId: (int) $locked->id,
                auditableUuid: $locked->uuid,
                oldValues: $old,
                newValues: [
                    'name' => $locked->name,
                    'capacity' => $locked->capacity,
                    'room_id' => $locked->room_id,
                ],
                reason: $reason,
                metadata: ['organization_id' => $organizationId, 'user_id' => $actorUserId],
            ));

            return $locked;
        });
    }
}
