<?php

declare(strict_types=1);

namespace Modules\Academic\Services;

use Modules\Academic\Data\SessionCopyBranchPreview;
use Modules\Academic\Models\AcademicClass;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\StudyGroup;
use Modules\Academic\Models\StudyGroupLevel;
use Modules\Academic\Models\StudyGroupSubject;
use Modules\Academic\Models\Subject;
use Modules\Core\Tenancy\Tenancy;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Room;
use Modules\Organization\Models\Shift;

/**
 * Computes per-branch copy counts, skips, refusal reasons, warnings, and copyable source classes
 * for the new session wizard (Owner Decision J).
 */
final class SessionCopyPreviewBuilder
{
    public function __construct(
        private readonly AcademicCompatibilityValidator $compatibility,
    ) {}

    /**
     * @param  list<int>  $branchIds
     * @return array{
     *     branches: list<SessionCopyBranchPreview>,
     *     copyable_classes: list<array{source_class_id: int, branch_id: int}>,
     *     totals: array{classes_to_create: int, sections_to_create: int, subjects_to_create: int, classes_skipped: int, refused_count: int}
     * }
     */
    public function build(
        AcademicSession $source,
        AcademicSession $target,
        array $branchIds,
        bool $copySubjectsFromSource,
    ): array {
        $organizationId = Tenancy::current()->requireOrganization();
        $branchPreviews = [];
        $copyableClasses = [];
        $totals = [
            'classes_to_create' => 0,
            'sections_to_create' => 0,
            'subjects_to_create' => 0,
            'classes_skipped' => 0,
            'refused_count' => 0,
        ];

        $branches = Branch::query()
            ->whereIn('id', $branchIds)
            ->where('institution_id', $target->institution_id)
            ->orderBy('name')
            ->get();

        foreach ($branches as $branch) {
            $availableWings = array_map(static fn ($w): string => $w->value, $this->compatibility->availableWings($branch));

            $sourceClasses = Tenancy::bypass(
                static fn () => AcademicClass::query()
                    ->where('organization_id', $organizationId)
                    ->where('branch_id', $branch->id)
                    ->where('academic_session_id', $source->id)
                    ->where('is_active', true)
                    ->with(['educationLevel', 'studyGroup'])
                    ->orderBy('display_order')
                    ->orderBy('id')
                    ->get(),
                'Preview source classes for session copy wizard (DEC-246).',
            );

            $existingTargetKeys = Tenancy::bypass(
                static fn (): array => AcademicClass::query()
                    ->where('organization_id', $organizationId)
                    ->where('branch_id', $branch->id)
                    ->where('academic_session_id', $target->id)
                    ->whereNull('deleted_at')
                    ->get(['education_level_id', 'study_group_id'])
                    ->map(static fn (AcademicClass $c): string => $c->education_level_id.':'.$c->study_group_id)
                    ->all(),
                'Check existing target classes for session copy preview (DEC-246).',
            );

            $classesToCreate = 0;
            $sectionsToCreate = 0;
            $subjectsToCreate = 0;
            $classesSkipped = 0;
            $refused = [];
            $warnings = [];

            foreach ($sourceClasses as $sourceClass) {
                $pairKey = $sourceClass->education_level_id.':'.$sourceClass->study_group_id;
                if (in_array($pairKey, $existingTargetKeys, true)) {
                    $classesSkipped++;

                    continue;
                }

                $reason = $this->refusalReason($sourceClass, $target);
                if ($reason !== null) {
                    $refused[] = [
                        'name' => $sourceClass->displayName(),
                        'reason' => $reason,
                    ];

                    continue;
                }

                $classesToCreate++;
                $copyableClasses[] = [
                    'source_class_id' => (int) $sourceClass->id,
                    'branch_id' => (int) $branch->id,
                ];

                $sections = Tenancy::bypass(
                    static fn () => Section::query()
                        ->where('organization_id', $organizationId)
                        ->where('academic_class_id', $sourceClass->id)
                        ->where('is_active', true)
                        ->with(['shift', 'room'])
                        ->get(),
                    'Preview source sections for session copy wizard.',
                );

                $sectionsToCreate += $sections->count();
                foreach ($sections as $section) {
                    if ($section->shift_id !== null) {
                        $shift = $section->shift;
                        if (! $shift instanceof Shift || $shift->trashed() || (int) $shift->branch_id !== (int) $branch->id) {
                            $warnings[] = __('academic::screens.wizard.warnings.shift_cleared', [
                                'class' => $sourceClass->displayName(),
                                'section' => $section->name,
                            ]);
                        }
                    }

                    if ($section->room_id !== null) {
                        $room = $section->room;
                        if (! $room instanceof Room || $room->trashed() || ! $room->is_active || (int) $room->branch_id !== (int) $branch->id) {
                            $warnings[] = __('academic::screens.wizard.warnings.room_cleared', [
                                'class' => $sourceClass->displayName(),
                                'section' => $section->name,
                            ]);
                        }
                    }

                    if ($section->wing !== null && ! in_array($section->wing->value, $availableWings, true)) {
                        $warnings[] = __('academic::screens.wizard.warnings.wing_cleared', [
                            'class' => $sourceClass->displayName(),
                            'section' => $section->name,
                        ]);
                    }
                }

                if ($copySubjectsFromSource) {
                    $count = Tenancy::bypass(
                        static fn (): int => ClassSubject::query()
                            ->where('organization_id', $organizationId)
                            ->where('academic_class_id', $sourceClass->id)
                            ->where('is_active', true)
                            ->whereIn('subject_id', Subject::query()->where('is_active', true)->select('id'))
                            ->count(),
                        'Preview source class subjects for session copy wizard.',
                    );
                } else {
                    $count = StudyGroupSubject::query()
                        ->where('study_group_id', $sourceClass->study_group_id)
                        ->where('education_level_id', $sourceClass->education_level_id)
                        ->whereIn('subject_id', Subject::query()->where('is_active', true)->select('id'))
                        ->count();
                }

                $subjectsToCreate += $count;
            }

            $totals['classes_to_create'] += $classesToCreate;
            $totals['sections_to_create'] += $sectionsToCreate;
            $totals['subjects_to_create'] += $subjectsToCreate;
            $totals['classes_skipped'] += $classesSkipped;
            $totals['refused_count'] += count($refused);

            $branchPreviews[] = new SessionCopyBranchPreview(
                branchId: (int) $branch->id,
                branchName: $branch->name,
                classesToCreate: $classesToCreate,
                sectionsToCreate: $sectionsToCreate,
                subjectsToCreate: $subjectsToCreate,
                classesSkipped: $classesSkipped,
                refused: $refused,
                warnings: array_values(array_unique($warnings)),
            );
        }

        return [
            'branches' => $branchPreviews,
            'copyable_classes' => $copyableClasses,
            'totals' => $totals,
        ];
    }

    private function refusalReason(AcademicClass $sourceClass, AcademicSession $target): ?string
    {
        $level = $sourceClass->educationLevel;
        if (! $level instanceof EducationLevel || $level->trashed() || ! $level->is_active) {
            return __('academic::screens.wizard.refused.level_inactive');
        }

        $group = $sourceClass->studyGroup;
        if (! $group instanceof StudyGroup || $group->trashed() || ! $group->is_active) {
            return __('academic::screens.wizard.refused.group_inactive');
        }

        $stillMapped = StudyGroupLevel::query()
            ->where('study_group_id', $group->id)
            ->where('education_level_id', $level->id)
            ->exists();
        if (! $stillMapped) {
            return __('academic::screens.wizard.refused.group_level_unmapped');
        }

        if (
            ! $this->compatibility->tracksCompatible($target->track, $level->track)
            || ! $this->compatibility->tracksCompatible($target->track, $group->track)
        ) {
            return __('academic::screens.wizard.refused.track_mismatch', ['track' => $target->track->label()]);
        }

        return null;
    }
}
