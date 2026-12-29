<?php

declare(strict_types=1);

namespace Modules\Academic\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Contracts\SectionEnrollmentCounter;
use Modules\Academic\Contracts\SessionStateGuard;
use Modules\Academic\Enums\SectionWing;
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

final class UpdateSection
{
    public function __construct(
        private readonly AuditRecorder $audit,
        private readonly SessionStateGuard $sessionState,
        private readonly AcademicCompatibilityValidator $compatibility,
        private readonly SectionEnrollmentCounter $enrollmentCounter,
    ) {}

    /**
     * @param  array{
     *     name?: string,
     *     capacity?: int,
     *     shift?: Shift|null,
     *     wing?: SectionWing|null,
     *     room?: Room|null,
     *     display_order?: int|null
     * }  $data
     */
    public function execute(
        Section $section,
        array $data,
        int $actorUserId,
        ?string $reason = null,
    ): Section {
        $organizationId = Tenancy::current()->requireOrganization();

        return DB::transaction(function () use ($section, $data, $actorUserId, $organizationId, $reason): Section {
            /** @var Section $locked */
            $locked = Section::query()->whereKey($section->getKey())->lockForUpdate()->firstOrFail();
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
                'shift_id' => $locked->shift_id,
                'wing' => $locked->wing?->value,
                'room_id' => $locked->room_id,
                'display_order' => $locked->display_order,
            ];

            $newName = array_key_exists('name', $data) ? mb_substr(trim((string) $data['name']), 0, 30) : $locked->name;
            if ($newName === '') {
                throw new DomainRuleViolation(
                    errorCode: 'academic.section_name_required',
                    translationKey: 'academic::errors.section_name_required',
                );
            }

            if ($newName !== $locked->name) {
                $duplicate = Section::query()
                    ->withoutGlobalScopes()
                    ->where('organization_id', $organizationId)
                    ->where('academic_class_id', $locked->academic_class_id)
                    ->where('name', $newName)
                    ->where('id', '!=', $locked->id)
                    ->whereNull('deleted_at')
                    ->exists();

                if ($duplicate) {
                    throw new DomainRuleViolation(
                        errorCode: 'academic.section_name_exists',
                        translationKey: 'academic::errors.section_name_exists',
                        context: ['name' => $newName],
                    );
                }
            }

            $newCapacity = array_key_exists('capacity', $data) ? (int) $data['capacity'] : $locked->capacity;
            if ($newCapacity < 1) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.section_invalid_capacity',
                    translationKey: 'academic::errors.section_invalid_capacity',
                );
            }

            // BR-ACD-07 / Owner Decision H: capacity cannot drop below active student count.
            $activeStudents = $this->enrollmentCounter->countActive($locked);
            if ($newCapacity < $activeStudents) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.section_capacity_below_strength',
                    translationKey: 'academic::errors.section_capacity_below_strength',
                    context: ['count' => $activeStudents],
                );
            }

            $newWing = array_key_exists('wing', $data)
                ? $this->compatibility->resolveAndValidateWing($branch, $data['wing'])
                : $locked->wing;

            $newShiftId = $locked->shift_id;
            if (array_key_exists('shift', $data)) {
                $newShiftId = $this->compatibility->resolveAndValidateShift($branch, $data['shift'])?->id;
            }

            $newRoomId = $locked->room_id;
            if (array_key_exists('room', $data)) {
                $newRoomId = $this->compatibility->validateRoom($branch, $data['room'])?->id;
            }

            $newOrder = array_key_exists('display_order', $data) && is_int($data['display_order'])
                ? max(0, $data['display_order'])
                : $locked->display_order;

            Section::withoutAuditing(static function () use ($locked, $newName, $newCapacity, $newWing, $newShiftId, $newRoomId, $newOrder, $actorUserId): void {
                $locked->name = $newName;
                $locked->capacity = $newCapacity;
                $locked->wing = $newWing;
                $locked->shift_id = $newShiftId;
                $locked->room_id = $newRoomId;
                $locked->display_order = $newOrder;
                $locked->updated_by = $actorUserId;
                $locked->save();
            });

            $this->audit->record(new AuditEntry(
                action: 'academic.section.updated',
                module: 'academic',
                auditableType: 'section',
                auditableId: (int) $locked->id,
                auditableUuid: $locked->uuid,
                oldValues: $old,
                newValues: [
                    'name' => $locked->name,
                    'capacity' => $locked->capacity,
                    'shift_id' => $locked->shift_id,
                    'wing' => $locked->wing?->value,
                    'room_id' => $locked->room_id,
                    'display_order' => $locked->display_order,
                ],
                reason: $reason,
                metadata: ['organization_id' => $organizationId, 'user_id' => $actorUserId],
            ));

            return $locked;
        });
    }
}
