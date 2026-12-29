<?php

declare(strict_types=1);

namespace Modules\Academic\Services;

use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Enums\SectionWing;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\StudyGroup;
use Modules\Academic\Models\StudyGroupLevel;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Room;
use Modules\Organization\Models\Shift;

/**
 * Shared compatibility checks for Owner Decisions C and F so screens, wizard,
 * import, and onboarding enforce identical rules inside Actions.
 */
final class AcademicCompatibilityValidator
{
    public function tracksCompatible(AcademicTrack $sessionTrack, AcademicTrack $itemTrack): bool
    {
        return $sessionTrack === AcademicTrack::Common
            || $itemTrack === AcademicTrack::Common
            || $sessionTrack === $itemTrack;
    }

    public function assertClassOfferingValid(
        Branch $branch,
        AcademicSession $session,
        EducationLevel $level,
        StudyGroup $group,
    ): void {
        $institutionId = (int) $branch->institution_id;

        if (
            (int) $session->institution_id !== $institutionId
            || (int) $level->institution_id !== $institutionId
            || (int) $group->institution_id !== $institutionId
        ) {
            throw new DomainRuleViolation(
                errorCode: 'academic.cross_institution_mismatch',
                translationKey: 'academic::errors.cross_institution_mismatch',
            );
        }

        if (! $level->is_active) {
            throw new DomainRuleViolation(
                errorCode: 'academic.level_inactive',
                translationKey: 'academic::errors.level_inactive',
                context: ['name' => $level->displayName()],
            );
        }

        if (! $group->is_active) {
            throw new DomainRuleViolation(
                errorCode: 'academic.study_group_inactive',
                translationKey: 'academic::errors.study_group_inactive',
                context: ['name' => $group->displayName()],
            );
        }

        if (! $this->tracksCompatible($session->track, $level->track)) {
            throw new DomainRuleViolation(
                errorCode: 'academic.track_mismatch',
                translationKey: 'academic::errors.track_mismatch',
                context: ['item' => $level->displayName(), 'track' => $session->track->label()],
            );
        }

        if (! $this->tracksCompatible($session->track, $group->track)) {
            throw new DomainRuleViolation(
                errorCode: 'academic.track_mismatch',
                translationKey: 'academic::errors.track_mismatch',
                context: ['item' => $group->displayName(), 'track' => $session->track->label()],
            );
        }

        $offered = StudyGroupLevel::query()
            ->where('study_group_id', $group->id)
            ->where('education_level_id', $level->id)
            ->exists();

        if (! $offered) {
            throw new DomainRuleViolation(
                errorCode: 'academic.level_not_offered_by_group',
                translationKey: 'academic::errors.level_not_offered_by_group',
                context: ['level' => $level->displayName(), 'group' => $group->displayName()],
            );
        }
    }

    /**
     * Empty branches.available_wings means ["combined"] only (Owner Decision F).
     *
     * @return list<SectionWing>
     */
    public function availableWings(Branch $branch): array
    {
        $raw = $branch->available_wings;
        if (! is_array($raw) || $raw === []) {
            return [SectionWing::Combined];
        }

        $wings = [];
        foreach ($raw as $value) {
            $wing = SectionWing::tryFrom(strtolower(trim($value)));
            if ($wing instanceof SectionWing && ! in_array($wing, $wings, true)) {
                $wings[] = $wing;
            }
        }

        return $wings !== [] ? $wings : [SectionWing::Combined];
    }

    public function resolveAndValidateWing(Branch $branch, ?SectionWing $requested): SectionWing
    {
        $allowed = $this->availableWings($branch);

        if ($requested === null) {
            if (count($allowed) === 1) {
                return $allowed[0];
            }

            throw new DomainRuleViolation(
                errorCode: 'academic.wing_required',
                translationKey: 'academic::errors.wing_required',
            );
        }

        if (! in_array($requested, $allowed, true)) {
            throw new DomainRuleViolation(
                errorCode: 'academic.wing_not_available',
                translationKey: 'academic::errors.wing_not_available',
                context: ['wing' => $requested->label()],
            );
        }

        return $requested;
    }

    public function resolveAndValidateShift(Branch $branch, ?Shift $requested): ?Shift
    {
        $shifts = Shift::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $branch->organization_id)
            ->where('branch_id', $branch->id)
            ->whereNull('deleted_at')
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get();

        if ($requested === null) {
            if ($shifts->isEmpty()) {
                return null;
            }

            if ($shifts->count() === 1) {
                /** @var Shift $only */
                $only = $shifts->first();

                return $only;
            }

            throw new DomainRuleViolation(
                errorCode: 'academic.shift_required',
                translationKey: 'academic::errors.shift_required',
            );
        }

        if ((int) $requested->branch_id !== (int) $branch->id || $requested->trashed()) {
            throw new DomainRuleViolation(
                errorCode: 'academic.shift_not_usable',
                translationKey: 'academic::errors.shift_not_usable',
            );
        }

        return $requested;
    }

    public function validateRoom(Branch $branch, ?Room $room): ?Room
    {
        if ($room === null) {
            return null;
        }

        if ((int) $room->branch_id !== (int) $branch->id || $room->trashed() || ! $room->is_active) {
            throw new DomainRuleViolation(
                errorCode: 'academic.room_not_usable',
                translationKey: 'academic::errors.room_not_usable',
            );
        }

        return $room;
    }
}
