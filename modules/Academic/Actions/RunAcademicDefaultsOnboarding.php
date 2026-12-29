<?php

declare(strict_types=1);

namespace Modules\Academic\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Enums\SessionStatus;
use Modules\Academic\Models\AcademicClass;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\StudyGroup;
use Modules\Academic\Services\SessionDefaultsResolver;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Tenancy\Tenancy;
use Modules\Organization\Contracts\InstitutionCurriculumUpdater;
use Modules\Organization\Contracts\OnboardingSteps;
use Modules\Organization\Enums\BranchStatus;
use Modules\Organization\Enums\InstitutionCurriculum;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Institution;
use Modules\Organization\Models\Shift;

/**
 * Owner Decision L: idempotent onboarding step "academic defaults".
 */
final class RunAcademicDefaultsOnboarding
{
    public const STEP_KEY = 'academic_defaults';

    public function __construct(
        private readonly AuditRecorder $audit,
        private readonly ApplyAcademicTemplate $applyTemplate,
        private readonly CreateSession $createSession,
        private readonly CreateAcademicClass $createClass,
        private readonly CreateSection $createSection,
        private readonly SessionDefaultsResolver $defaultsResolver,
        private readonly InstitutionCurriculumUpdater $curriculumUpdater,
        private readonly OnboardingSteps $onboardingSteps,
    ) {}

    public function isScenarioA(): bool
    {
        $institutions = Institution::query()->where('is_active', true)->get();
        if ($institutions->count() !== 1) {
            return false;
        }

        $branches = Branch::query()
            ->where('institution_id', $institutions->first()->id)
            ->where('status', BranchStatus::Active->value)
            ->get();

        return $branches->count() === 1;
    }

    public function isComplete(): bool
    {
        $institutions = Institution::query()->where('is_active', true)->get();
        if ($institutions->isEmpty()) {
            return false;
        }

        $organizationId = Tenancy::current()->requireOrganization();
        $scenarioA = $this->isScenarioA();

        foreach ($institutions as $institution) {
            $hasLevels = EducationLevel::query()->where('institution_id', $institution->id)->exists();
            if (! $hasLevels) {
                return false;
            }

            $hasSession = AcademicSession::query()
                ->where('institution_id', $institution->id)
                ->whereIn('status', [SessionStatus::Planning->value, SessionStatus::Active->value])
                ->exists();
            if (! $hasSession) {
                return false;
            }

            if ($scenarioA) {
                $hasClass = Tenancy::bypass(
                    static fn (): bool => AcademicClass::query()
                        ->where('organization_id', $organizationId)
                        ->where('is_active', true)
                        ->whereHas('branch', static fn ($q) => $q->where('institution_id', $institution->id))
                        ->exists(),
                    'Check academic defaults onboarding completion for Scenario A.',
                );
                if (! $hasClass) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @param  array<string, array{curriculum?: string, apply_template?: bool, create_session?: bool, session_name?: string, starts_on?: string, ends_on?: string}>  $institutionsInput
     * @param  list<array{level_uuid: string, group_uuid: string}>  $selectedClassPairs
     * @return array{completed: bool, created_classes: int, created_sections: int, created_sessions: int, levels_applied: int}
     */
    public function execute(
        array $institutionsInput,
        array $selectedClassPairs,
        string $sectionName,
        int $sectionCapacity,
        int $actorUserId,
    ): array {
        $organizationId = Tenancy::current()->requireOrganization();
        $createdClasses = 0;
        $createdSections = 0;
        $createdSessions = 0;
        $levelsApplied = 0;

        DB::transaction(function () use (
            $institutionsInput,
            $selectedClassPairs,
            $sectionName,
            $sectionCapacity,
            $actorUserId,
            $organizationId,
            &$createdClasses,
            &$createdSections,
            &$createdSessions,
            &$levelsApplied,
        ): void {
            $activeInstitutions = Institution::query()->where('is_active', true)->orderBy('id')->get();

            foreach ($activeInstitutions as $institution) {
                $input = $institutionsInput[$institution->uuid] ?? [];
                $hasLevels = EducationLevel::query()->where('institution_id', $institution->id)->exists();

                // Curriculum can be updated only while the institution has no levels yet (Owner Decision L).
                if (! $hasLevels && isset($input['curriculum'])) {
                    $newCurriculum = InstitutionCurriculum::tryFrom((string) $input['curriculum']);
                    if ($newCurriculum instanceof InstitutionCurriculum && $newCurriculum !== $institution->curriculum) {
                        $institution = $this->curriculumUpdater->updateCurriculum($institution, $newCurriculum);
                    }
                }

                // Apply P03.1 template idempotently when requested (default true if no levels exist).
                $shouldApply = array_key_exists('apply_template', $input) ? (bool) $input['apply_template'] : ! $hasLevels;
                if ($shouldApply) {
                    $result = $this->applyTemplate->execute($institution, $institution->curriculum, $actorUserId);
                    $levelsApplied += $result->levelsCreated;
                }

                // Create first planning session if requested or missing.
                $track = match ($institution->curriculum) {
                    InstitutionCurriculum::Cambridge => AcademicTrack::Cambridge,
                    InstitutionCurriculum::Dual => AcademicTrack::Common,
                    InstitutionCurriculum::National => AcademicTrack::National,
                };

                $existingSession = AcademicSession::query()
                    ->where('institution_id', $institution->id)
                    ->whereIn('status', [SessionStatus::Planning->value, SessionStatus::Active->value])
                    ->first();

                if ($existingSession === null) {
                    $startYear = $this->defaultsResolver->suggestStartYear($institution, $track);
                    $dates = $this->defaultsResolver->resolveDates($institution, $track, $startYear);

                    $this->createSession->execute(
                        institution: $institution,
                        data: [
                            'track' => $track,
                            'name' => is_string($input['session_name'] ?? null) && trim($input['session_name']) !== ''
                                ? trim($input['session_name'])
                                : $dates['suggested_name'],
                            'starts_on' => is_string($input['starts_on'] ?? null) && trim($input['starts_on']) !== ''
                                ? trim($input['starts_on'])
                                : $dates['starts_on']->toDateString(),
                            'ends_on' => is_string($input['ends_on'] ?? null) && trim($input['ends_on']) !== ''
                                ? trim($input['ends_on'])
                                : $dates['ends_on']->toDateString(),
                            'admission_opens_on' => $dates['admission_opens_on']->toDateString(),
                            'admission_closes_on' => $dates['admission_closes_on']->toDateString(),
                            'promotion_date' => $dates['promotion_date']->toDateString(),
                        ],
                        actorUserId: $actorUserId,
                        reason: 'Created during academic defaults onboarding step.',
                    );
                    $createdSessions++;
                }
            }

            if ($this->isScenarioA() && $selectedClassPairs !== []) {
                /** @var Institution $onlyInst */
                $onlyInst = $activeInstitutions->first();
                /** @var Branch $onlyBranch */
                $onlyBranch = Branch::query()
                    ->where('institution_id', $onlyInst->id)
                    ->where('status', BranchStatus::Active->value)
                    ->firstOrFail();

                $targetSession = AcademicSession::query()
                    ->where('institution_id', $onlyInst->id)
                    ->whereIn('status', [SessionStatus::Planning->value, SessionStatus::Active->value])
                    ->orderByRaw("CASE WHEN status = 'planning' THEN 0 ELSE 1 END")
                    ->first();

                if ($targetSession instanceof AcademicSession) {
                    /** @var Shift|null $defaultShift */
                    $defaultShift = Shift::query()
                        ->withoutGlobalScopes()
                        ->where('organization_id', $organizationId)
                        ->where('branch_id', $onlyBranch->id)
                        ->whereNull('deleted_at')
                        ->orderByDesc('is_default')
                        ->orderBy('id')
                        ->first();

                    $resolvedSectionName = trim($sectionName) !== '' ? trim($sectionName) : 'A';
                    $resolvedCapacity = max(1, $sectionCapacity);

                    foreach ($selectedClassPairs as $pair) {
                        $level = EducationLevel::query()
                            ->where('institution_id', $onlyInst->id)
                            ->where('uuid', $pair['level_uuid'])
                            ->first();
                        $group = StudyGroup::query()
                            ->where('institution_id', $onlyInst->id)
                            ->where('uuid', $pair['group_uuid'])
                            ->first();

                        if (! $level instanceof EducationLevel || ! $group instanceof StudyGroup) {
                            continue;
                        }

                        $class = AcademicClass::query()
                            ->withoutGlobalScopes()
                            ->where('organization_id', $organizationId)
                            ->where('branch_id', $onlyBranch->id)
                            ->where('academic_session_id', $targetSession->id)
                            ->where('education_level_id', $level->id)
                            ->where('study_group_id', $group->id)
                            ->whereNull('deleted_at')
                            ->first();

                        if (! $class instanceof AcademicClass) {
                            $class = $this->createClass->execute(
                                branch: $onlyBranch,
                                session: $targetSession,
                                level: $level,
                                group: $group,
                                actorUserId: $actorUserId,
                                reason: 'Created during academic defaults onboarding.',
                            );
                            $createdClasses++;
                        }

                        $sectionExists = Section::query()
                            ->withoutGlobalScopes()
                            ->where('organization_id', $organizationId)
                            ->where('academic_class_id', $class->id)
                            ->where('name', $resolvedSectionName)
                            ->whereNull('deleted_at')
                            ->exists();

                        if (! $sectionExists) {
                            $this->createSection->execute(
                                class: $class,
                                data: [
                                    'name' => $resolvedSectionName,
                                    'capacity' => $resolvedCapacity,
                                    'shift' => $defaultShift,
                                    'wing' => null,
                                    'room' => null,
                                ],
                                actorUserId: $actorUserId,
                                reason: 'Created during academic defaults onboarding.',
                            );
                            $createdSections++;
                        }
                    }
                }
            }

            $this->audit->record(new AuditEntry(
                action: 'academic.onboarding.defaults_saved',
                module: 'academic',
                auditableType: 'organization',
                auditableId: $organizationId,
                auditableUuid: Tenancy::current()->organizationUuid,
                oldValues: null,
                newValues: [
                    'levels_applied' => $levelsApplied,
                    'sessions_created' => $createdSessions,
                    'classes_created' => $createdClasses,
                    'sections_created' => $createdSections,
                ],
                reason: 'Academic defaults onboarding saved.',
                metadata: ['organization_id' => $organizationId, 'user_id' => $actorUserId],
            ));
        });

        $completed = $this->isComplete();
        if ($completed) {
            $this->onboardingSteps->complete(self::STEP_KEY, $actorUserId);
        }

        return [
            'completed' => $completed,
            'created_classes' => $createdClasses,
            'created_sections' => $createdSections,
            'created_sessions' => $createdSessions,
            'levels_applied' => $levelsApplied,
        ];
    }
}
