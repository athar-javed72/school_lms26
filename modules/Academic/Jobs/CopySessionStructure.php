<?php

declare(strict_types=1);

namespace Modules\Academic\Jobs;

use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Modules\Academic\Actions\CreateAcademicClass;
use Modules\Academic\Models\AcademicClass;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\StudyGroup;
use Modules\Academic\Models\Subject;
use Modules\Academic\Services\AcademicCompatibilityValidator;
use Modules\Core\Contracts\Authorization\PermissionChecker;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Jobs\Middleware\TenantAware;
use Modules\Core\Models\BulkOperation;
use Modules\Core\Services\BulkOperationRunner;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Room;
use Modules\Organization\Models\Shift;
use Throwable;

/**
 * Copies one source academic class (with its active sections and subjects) into a planning
 * target session inside a single DB transaction (DEC-246, Owner Decision J).
 */
final class CopySessionStructure implements ShouldQueue
{
    use Batchable;
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public bool $tenantCaptured = true;

    public int $tenantOrganizationId;

    public ?string $tenantOrganizationUuid;

    public ?int $tenantBranchId;

    /** @var list<int> */
    public array $tenantAllowedBranchIds;

    public ?int $tenantUserId;

    public ?string $tenantCorrelationId;

    public ?string $tenantLocale;

    public ?string $tenantTimezone;

    public bool $tenantReadOnly;

    public function __construct(
        public readonly int $bulkOperationId,
        public readonly int $sourceClassId,
        public readonly int $sourceSessionId,
        public readonly int $targetSessionId,
        public readonly int $branchId,
        public readonly int $actorUserId,
        public readonly bool $copySubjectsFromSource,
    ) {
        $context = Tenancy::current();
        $this->tenantOrganizationId = $context->requireOrganization();
        $this->tenantOrganizationUuid = $context->organizationUuid;
        $this->tenantBranchId = $branchId;
        $this->tenantAllowedBranchIds = array_values(array_unique([...$context->allowedBranchIds, $branchId]));
        $this->tenantUserId = $actorUserId;
        $this->tenantCorrelationId = $context->correlationId;
        $this->tenantLocale = $context->locale;
        $this->tenantTimezone = $context->timezone;
        $this->tenantReadOnly = $context->readOnly;
        $this->onQueue('bulk');
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new TenantAware];
    }

    public function handle(
        BulkOperationRunner $runner,
        PermissionChecker $permissions,
        CreateAcademicClass $createClass,
        AcademicCompatibilityValidator $compatibility,
    ): void {
        if ($this->batch()?->cancelled()) {
            return;
        }

        $operation = BulkOperation::query()->find($this->bulkOperationId);
        if (! $operation instanceof BulkOperation) {
            return;
        }

        try {
            $outcome = $this->copyOneClass($permissions, $createClass, $compatibility);
            $this->mergeSummary($runner, $operation, $outcome, failed: false);
        } catch (Throwable $e) {
            $message = $e instanceof DomainRuleViolation
                ? $e->translatedMessage()
                : $e->getMessage();

            $this->mergeSummary($runner, $operation, [
                'error' => [
                    'source_class_id' => $this->sourceClassId,
                    'branch_id' => $this->branchId,
                    'message' => $message,
                ],
            ], failed: true);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function copyOneClass(
        PermissionChecker $permissions,
        CreateAcademicClass $createClass,
        AcademicCompatibilityValidator $compatibility,
    ): array {
        // Re-check starter's permissions at execution time (Owner Decision J).
        $user = User::query()
            ->where('organization_id', $this->tenantOrganizationId)
            ->where('status', UserStatus::Active->value)
            ->find($this->actorUserId);

        if (
            ! $user instanceof User
            || ! $permissions->can($user, 'academic.class.create', $this->branchId)
            || ! $permissions->can($user, 'academic.section.create', $this->branchId)
        ) {
            throw new DomainRuleViolation(
                errorCode: 'academic.wizard_permission_revoked',
                translationKey: 'academic::errors.wizard_permission_revoked',
            );
        }

        $organizationId = $this->tenantOrganizationId;
        $branchId = $this->branchId;

        return DB::transaction(function () use ($createClass, $compatibility, $organizationId, $branchId): array {
            /** @var AcademicSession $target */
            $target = AcademicSession::query()->whereKey($this->targetSessionId)->lockForUpdate()->firstOrFail();
            if ($target->status->value !== 'planning') {
                throw new DomainRuleViolation(
                    errorCode: 'academic.wizard_target_not_planning',
                    translationKey: 'academic::errors.wizard_target_not_planning',
                );
            }

            /** @var AcademicSession|null $source */
            $source = AcademicSession::query()->whereKey($this->sourceSessionId)->first();
            if (! $source instanceof AcademicSession || ! $compatibility->tracksCompatible($target->track, $source->track)) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.wizard_incompatible_sessions',
                    translationKey: 'academic::errors.wizard_incompatible_sessions',
                );
            }

            /** @var Branch $branch */
            $branch = Branch::query()->whereKey($branchId)->firstOrFail();

            /** @var AcademicClass|null $sourceClass */
            $sourceClass = AcademicClass::query()
                ->where('branch_id', $branchId)
                ->where('academic_session_id', $source->id)
                ->where('is_active', true)
                ->whereKey($this->sourceClassId)
                ->first();

            if (! $sourceClass instanceof AcademicClass) {
                return ['skipped' => 1, 'branch_id' => $branchId];
            }

            // Never touch an existing class in the target session (including its sections and subjects).
            $alreadyExists = AcademicClass::query()
                ->where('branch_id', $branchId)
                ->where('academic_session_id', $target->id)
                ->where('education_level_id', $sourceClass->education_level_id)
                ->where('study_group_id', $sourceClass->study_group_id)
                ->whereNull('deleted_at')
                ->lockForUpdate()
                ->exists();

            if ($alreadyExists) {
                return ['skipped' => 1, 'branch_id' => $branchId];
            }

            /** @var EducationLevel $level */
            $level = EducationLevel::query()->whereKey($sourceClass->education_level_id)->firstOrFail();
            /** @var StudyGroup $group */
            $group = StudyGroup::query()->whereKey($sourceClass->study_group_id)->firstOrFail();

            $newClass = $createClass->execute(
                branch: $branch,
                session: $target,
                level: $level,
                group: $group,
                data: [
                    'name' => $sourceClass->name,
                    'name_ur' => $sourceClass->name_ur,
                    'display_order' => $sourceClass->display_order,
                ],
                actorUserId: $this->actorUserId,
                reason: "Copied from session {$source->name} via bulk operation {$this->bulkOperationId}",
                copySubjectsFromTemplate: ! $this->copySubjectsFromSource,
            );

            $subjectsCreated = 0;
            if ($this->copySubjectsFromSource) {
                $sourceSubjects = ClassSubject::query()
                    ->where('academic_class_id', $sourceClass->id)
                    ->where('is_active', true)
                    ->with('subject')
                    ->get();

                ClassSubject::withoutAuditing(function () use ($sourceSubjects, $newClass, $branchId, $organizationId, &$subjectsCreated): void {
                    foreach ($sourceSubjects as $src) {
                        $subject = $src->subject;
                        if (! $subject instanceof Subject || $subject->trashed() || ! $subject->is_active) {
                            continue;
                        }

                        $cs = new ClassSubject([
                            'academic_class_id' => $newClass->id,
                            'subject_id' => $subject->id,
                            'requirement' => $src->requirement,
                            'alternative_set' => $src->alternative_set,
                            'elective_bucket' => $src->elective_bucket,
                            'periods_per_week' => $src->periods_per_week,
                            'components' => $src->components,
                            'qualification' => $src->qualification,
                            'is_active' => true,
                            'created_by' => $this->actorUserId,
                            'updated_by' => $this->actorUserId,
                        ]);
                        $cs->organization_id = $organizationId;
                        $cs->branch_id = $branchId;
                        $cs->save();
                        $subjectsCreated++;
                    }
                });
            } else {
                $subjectsCreated = ClassSubject::query()
                    ->where('academic_class_id', $newClass->id)
                    ->count();
            }

            $availableWings = array_map(static fn ($w): string => $w->value, $compatibility->availableWings($branch));
            $sectionsCreated = 0;
            $warnings = [];

            $sourceSections = Section::query()
                ->where('academic_class_id', $sourceClass->id)
                ->where('is_active', true)
                ->with(['shift', 'room'])
                ->orderBy('display_order')
                ->orderBy('id')
                ->get();

            Section::withoutAuditing(function () use (
                $sourceSections,
                $newClass,
                $target,
                $branchId,
                $organizationId,
                $availableWings,
                $sourceClass,
                &$sectionsCreated,
                &$warnings,
            ): void {
                foreach ($sourceSections as $srcSec) {
                    $shiftId = null;
                    if ($srcSec->shift_id !== null) {
                        $shift = $srcSec->shift;
                        if ($shift instanceof Shift && ! $shift->trashed() && (int) $shift->branch_id === $branchId) {
                            $shiftId = (int) $shift->id;
                        } else {
                            $warnings[] = __('academic::screens.wizard.warnings.shift_cleared', [
                                'class' => $sourceClass->displayName(),
                                'section' => $srcSec->name,
                            ]);
                        }
                    }

                    $roomId = null;
                    if ($srcSec->room_id !== null) {
                        $room = $srcSec->room;
                        if ($room instanceof Room && ! $room->trashed() && $room->is_active && (int) $room->branch_id === $branchId) {
                            $roomId = (int) $room->id;
                        } else {
                            $warnings[] = __('academic::screens.wizard.warnings.room_cleared', [
                                'class' => $sourceClass->displayName(),
                                'section' => $srcSec->name,
                            ]);
                        }
                    }

                    $wing = $srcSec->wing;
                    if ($wing !== null && ! in_array($wing->value, $availableWings, true)) {
                        $warnings[] = __('academic::screens.wizard.warnings.wing_cleared', [
                            'class' => $sourceClass->displayName(),
                            'section' => $srcSec->name,
                        ]);
                        $wing = null;
                    }

                    $newSec = new Section([
                        'academic_class_id' => $newClass->id,
                        'academic_session_id' => $target->id,
                        'name' => $srcSec->name,
                        'capacity' => $srcSec->capacity,
                        'shift_id' => $shiftId,
                        'wing' => $wing,
                        'class_teacher_employee_id' => null,
                        'room_id' => $roomId,
                        'display_order' => $srcSec->display_order,
                        'is_active' => true,
                        'created_by' => $this->actorUserId,
                        'updated_by' => $this->actorUserId,
                    ]);
                    $newSec->organization_id = $organizationId;
                    $newSec->branch_id = $branchId;
                    $newSec->save();
                    $sectionsCreated++;
                }
            });

            return [
                'branch_id' => $branchId,
                'classes_created' => 1,
                'sections_created' => $sectionsCreated,
                'subjects_created' => $subjectsCreated,
                'skipped' => 0,
                'warnings' => $warnings,
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $outcome
     */
    private function mergeSummary(
        BulkOperationRunner $runner,
        BulkOperation $operation,
        array $outcome,
        bool $failed,
    ): void {
        DB::transaction(static function () use ($runner, $operation, $outcome, $failed): void {
            /** @var BulkOperation $row */
            $row = BulkOperation::query()->whereKey($operation->id)->lockForUpdate()->firstOrFail();
            $summary = is_array($row->summary) ? $row->summary : [];

            $branchStats = is_array($summary['branches'] ?? null) ? $summary['branches'] : [];
            $warnings = is_array($summary['warnings'] ?? null) ? $summary['warnings'] : [];
            $errors = is_array($summary['errors'] ?? null) ? $summary['errors'] : [];

            $bKey = isset($outcome['branch_id']) ? (string) $outcome['branch_id'] : null;
            if ($bKey !== null) {
                $existing = is_array($branchStats[$bKey] ?? null) ? $branchStats[$bKey] : [
                    'classes_created' => 0,
                    'sections_created' => 0,
                    'subjects_created' => 0,
                    'skipped' => 0,
                ];
                $existing['classes_created'] += (int) ($outcome['classes_created'] ?? 0);
                $existing['sections_created'] += (int) ($outcome['sections_created'] ?? 0);
                $existing['subjects_created'] += (int) ($outcome['subjects_created'] ?? 0);
                $existing['skipped'] += (int) ($outcome['skipped'] ?? 0);
                $branchStats[$bKey] = $existing;
            }

            if (isset($outcome['warnings']) && is_array($outcome['warnings'])) {
                foreach ($outcome['warnings'] as $warning) {
                    $warnings[] = $warning;
                }
            }

            if (isset($outcome['error'])) {
                $errors[] = $outcome['error'];
            }

            $summary['branches'] = $branchStats;
            $summary['classes_created'] = (int) ($summary['classes_created'] ?? 0) + (int) ($outcome['classes_created'] ?? 0);
            $summary['sections_created'] = (int) ($summary['sections_created'] ?? 0) + (int) ($outcome['sections_created'] ?? 0);
            $summary['subjects_created'] = (int) ($summary['subjects_created'] ?? 0) + (int) ($outcome['subjects_created'] ?? 0);
            $summary['classes_skipped'] = (int) ($summary['classes_skipped'] ?? 0) + (int) ($outcome['skipped'] ?? 0);
            $summary['warnings'] = array_values(array_unique($warnings));
            $summary['errors'] = $errors;

            $runner->recordChunkProgress(
                operation: $row,
                processedDelta: 1,
                failedDelta: $failed ? 1 : 0,
                summaryMerge: $summary,
            );
        });
    }
}
