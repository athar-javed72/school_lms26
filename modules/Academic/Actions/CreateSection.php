<?php

declare(strict_types=1);

namespace Modules\Academic\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Contracts\SessionStateGuard;
use Modules\Academic\Enums\SectionWing;
use Modules\Academic\Models\AcademicClass;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\Section;
use Modules\Academic\Services\AcademicCompatibilityValidator;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Room;
use Modules\Organization\Models\Shift;

final class CreateSection
{
    public function __construct(
        private readonly AuditRecorder $audit,
        private readonly SessionStateGuard $sessionState,
        private readonly AcademicCompatibilityValidator $compatibility,
    ) {}

    /**
     * @param  array{
     *     name: string,
     *     capacity: int,
     *     shift?: Shift|null,
     *     wing?: SectionWing|null,
     *     room?: Room|null,
     *     display_order?: int|null
     * }  $data
     */
    public function execute(
        AcademicClass $class,
        array $data,
        int $actorUserId,
        ?string $reason = null,
    ): Section {
        $organizationId = Tenancy::current()->requireOrganization();
        $name = mb_substr(trim($data['name']), 0, 30);
        $capacity = $data['capacity'];

        if ($name === '') {
            throw new DomainRuleViolation(
                errorCode: 'academic.section_name_required',
                translationKey: 'academic::errors.section_name_required',
            );
        }

        if ($capacity < 1) {
            throw new DomainRuleViolation(
                errorCode: 'academic.section_invalid_capacity',
                translationKey: 'academic::errors.section_invalid_capacity',
            );
        }

        return DB::transaction(function () use ($class, $data, $name, $capacity, $actorUserId, $organizationId, $reason): Section {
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

            /** @var Branch $branch */
            $branch = Branch::query()->withoutGlobalScopes()
                ->where('organization_id', $organizationId)
                ->whereKey($lockedClass->branch_id)
                ->firstOrFail();

            $wing = $this->compatibility->resolveAndValidateWing($branch, $data['wing'] ?? null);
            $shift = $this->compatibility->resolveAndValidateShift($branch, $data['shift'] ?? null);
            $room = $this->compatibility->validateRoom($branch, $data['room'] ?? null);

            /** @var Section|null $existing */
            $existing = Section::query()
                ->withoutGlobalScopes()
                ->where('organization_id', $organizationId)
                ->where('academic_class_id', $lockedClass->id)
                ->where('name', $name)
                ->whereNull('deleted_at')
                ->lockForUpdate()
                ->first();

            if ($existing instanceof Section) {
                if (! $existing->is_active) {
                    throw new DomainRuleViolation(
                        errorCode: 'academic.section_name_exists_inactive',
                        translationKey: 'academic::errors.section_name_exists_inactive',
                        context: ['name' => $name],
                    );
                }

                throw new DomainRuleViolation(
                    errorCode: 'academic.section_name_exists',
                    translationKey: 'academic::errors.section_name_exists',
                    context: ['name' => $name],
                );
            }

            $displayOrder = isset($data['display_order'])
                ? max(0, $data['display_order'])
                : (Section::query()->where('academic_class_id', $lockedClass->id)->count() + 1) * 10;

            $section = Section::withoutAuditing(static function () use (
                $lockedClass,
                $name,
                $capacity,
                $shift,
                $wing,
                $room,
                $displayOrder,
                $actorUserId,
                $organizationId,
            ): Section {
                $model = new Section([
                    'academic_class_id' => $lockedClass->id,
                    'academic_session_id' => $lockedClass->academic_session_id,
                    'name' => $name,
                    'capacity' => $capacity,
                    'shift_id' => $shift?->id,
                    'wing' => $wing,
                    'class_teacher_employee_id' => null,
                    'room_id' => $room?->id,
                    'display_order' => $displayOrder,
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
                action: 'academic.section.created',
                module: 'academic',
                auditableType: 'section',
                auditableId: (int) $section->id,
                auditableUuid: $section->uuid,
                oldValues: null,
                newValues: [
                    'academic_class_id' => (int) $section->academic_class_id,
                    'name' => $section->name,
                    'capacity' => $section->capacity,
                    'shift_id' => $section->shift_id,
                    'wing' => $section->wing?->value,
                    'room_id' => $section->room_id,
                ],
                reason: $reason,
                metadata: ['organization_id' => $organizationId, 'user_id' => $actorUserId],
            ));

            return $section;
        });
    }
}
