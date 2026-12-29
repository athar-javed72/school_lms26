<?php

declare(strict_types=1);

namespace Modules\Academic\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Contracts\SessionStateGuard;
use Modules\Academic\Models\AcademicClass;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\Subject;
use Modules\Academic\Models\TeachingGroup;
use Modules\Academic\Services\AcademicCompatibilityValidator;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Room;

final class CreateTeachingGroup
{
    public function __construct(
        private readonly AuditRecorder $audit,
        private readonly SessionStateGuard $sessionState,
        private readonly AcademicCompatibilityValidator $compatibility,
    ) {}

    /**
     * @param  array{name: string, capacity?: int|null, room?: Room|null}  $data
     */
    public function execute(
        AcademicClass $class,
        Subject $subject,
        array $data,
        int $actorUserId,
        ?string $reason = null,
    ): TeachingGroup {
        $organizationId = Tenancy::current()->requireOrganization();
        $name = mb_substr(trim($data['name']), 0, 60);
        $capacity = $data['capacity'] ?? null;

        if ($name === '') {
            throw new DomainRuleViolation(
                errorCode: 'academic.teaching_group_name_required',
                translationKey: 'academic::errors.teaching_group_name_required',
            );
        }

        if ($capacity !== null && $capacity < 1) {
            throw new DomainRuleViolation(
                errorCode: 'academic.teaching_group_invalid_capacity',
                translationKey: 'academic::errors.teaching_group_invalid_capacity',
            );
        }

        return DB::transaction(function () use ($class, $subject, $name, $capacity, $data, $actorUserId, $organizationId, $reason): TeachingGroup {
            /** @var AcademicClass $lockedClass */
            $lockedClass = AcademicClass::query()->whereKey($class->getKey())->lockForUpdate()->firstOrFail();
            /** @var AcademicSession $session */
            $session = AcademicSession::query()->whereKey($lockedClass->academic_session_id)->firstOrFail();
            $this->sessionState->assertCanCreateOrReactivate($session);

            if (! $lockedClass->is_active) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.class_inactive',
                    translationKey: 'academic::errors.class_inactive',
                );
            }

            $isClassSubject = ClassSubject::query()
                ->where('academic_class_id', $lockedClass->id)
                ->where('subject_id', $subject->id)
                ->where('is_active', true)
                ->exists();

            if (! $isClassSubject) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.teaching_group_subject_not_in_class',
                    translationKey: 'academic::errors.teaching_group_subject_not_in_class',
                    context: ['subject' => $subject->displayName()],
                );
            }

            /** @var Branch $branch */
            $branch = Branch::query()->withoutGlobalScopes()
                ->where('organization_id', $organizationId)
                ->whereKey($lockedClass->branch_id)
                ->firstOrFail();

            $room = $this->compatibility->validateRoom($branch, $data['room'] ?? null);

            /** @var TeachingGroup|null $existing */
            $existing = TeachingGroup::query()
                ->withoutGlobalScopes()
                ->where('organization_id', $organizationId)
                ->where('academic_class_id', $lockedClass->id)
                ->where('subject_id', $subject->id)
                ->where('name', $name)
                ->whereNull('deleted_at')
                ->lockForUpdate()
                ->first();

            if ($existing instanceof TeachingGroup) {
                if (! $existing->is_active) {
                    throw new DomainRuleViolation(
                        errorCode: 'academic.teaching_group_exists_inactive',
                        translationKey: 'academic::errors.teaching_group_exists_inactive',
                        context: ['name' => $name],
                    );
                }

                throw new DomainRuleViolation(
                    errorCode: 'academic.teaching_group_exists',
                    translationKey: 'academic::errors.teaching_group_exists',
                    context: ['name' => $name],
                );
            }

            $group = TeachingGroup::withoutAuditing(static function () use (
                $lockedClass,
                $subject,
                $name,
                $capacity,
                $room,
                $actorUserId,
                $organizationId,
            ): TeachingGroup {
                $model = new TeachingGroup([
                    'academic_class_id' => $lockedClass->id,
                    'academic_session_id' => $lockedClass->academic_session_id,
                    'subject_id' => $subject->id,
                    'name' => $name,
                    'capacity' => $capacity,
                    'room_id' => $room?->id,
                    'is_active' => true,
                    'created_by' => $actorUserId,
                    'updated_by' => $actorUserId,
                ]);
                $model->organization_id = $organizationId;
                $model->branch_id = (int) $lockedClass->branch_id;
                $model->save();

                return $model;
            });

            $this->audit->record(new AuditEntry(
                action: 'academic.teaching_group.created',
                module: 'academic',
                auditableType: 'teaching_group',
                auditableId: (int) $group->id,
                auditableUuid: $group->uuid,
                oldValues: null,
                newValues: [
                    'academic_class_id' => (int) $group->academic_class_id,
                    'subject_id' => (int) $group->subject_id,
                    'name' => $group->name,
                    'capacity' => $group->capacity,
                    'room_id' => $group->room_id,
                ],
                reason: $reason,
                metadata: ['organization_id' => $organizationId, 'user_id' => $actorUserId],
            ));

            return $group;
        });
    }
}
