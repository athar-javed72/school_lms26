<?php

declare(strict_types=1);

namespace Modules\Academic\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Modules\Academic\Actions\RunAcademicDefaultsOnboarding;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Enums\SessionStatus;
use Modules\Academic\Http\Requests\App\SaveAcademicOnboardingRequest;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\StudyGroup;
use Modules\Academic\Models\StudyGroupLevel;
use Modules\Academic\Services\SessionDefaultsResolver;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Organization\Enums\BranchStatus;
use Modules\Organization\Enums\InstitutionCurriculum;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Institution;

final class AcademicOnboardingController extends Controller
{
    public function show(
        Request $request,
        RunAcademicDefaultsOnboarding $action,
        SessionDefaultsResolver $defaultsResolver,
    ): View {
        Gate::authorize('organization.onboarding.manage');

        $institutions = Institution::query()->where('is_active', true)->orderBy('name')->get();
        $isScenarioA = $action->isScenarioA();
        $isComplete = $action->isComplete();

        $institutionData = [];
        foreach ($institutions as $institution) {
            $hasLevels = EducationLevel::query()->where('institution_id', $institution->id)->exists();
            $session = AcademicSession::query()
                ->where('institution_id', $institution->id)
                ->whereIn('status', [SessionStatus::Planning->value, SessionStatus::Active->value])
                ->first();

            $track = match ($institution->curriculum) {
                InstitutionCurriculum::Cambridge => AcademicTrack::Cambridge,
                InstitutionCurriculum::Dual => AcademicTrack::Common,
                InstitutionCurriculum::National => AcademicTrack::National,
            };

            $startYear = $defaultsResolver->suggestStartYear($institution, $track);
            $dates = $defaultsResolver->resolveDates($institution, $track, $startYear);

            $institutionData[] = [
                'institution' => $institution,
                'has_levels' => $hasLevels,
                'session' => $session,
                'track' => $track,
                'defaults' => $dates,
            ];
        }

        $scenarioALevels = [];
        $scenarioABranch = null;
        if ($isScenarioA && $institutions->isNotEmpty()) {
            /** @var Institution $onlyInst */
            $onlyInst = $institutions->first();
            $scenarioABranch = Branch::query()
                ->where('institution_id', $onlyInst->id)
                ->where('status', BranchStatus::Active->value)
                ->first();

            $levels = EducationLevel::query()
                ->where('institution_id', $onlyInst->id)
                ->where('is_active', true)
                ->orderBy('display_order')
                ->get();

            $groupsById = StudyGroup::query()
                ->where('institution_id', $onlyInst->id)
                ->where('is_active', true)
                ->get()
                ->keyBy('id');

            $linksByLevel = StudyGroupLevel::query()
                ->whereIn('education_level_id', $levels->pluck('id'))
                ->get()
                ->groupBy('education_level_id');

            foreach ($levels as $level) {
                $activeGroups = $linksByLevel->get($level->id, collect())
                    ->map(static fn (StudyGroupLevel $link) => $groupsById->get($link->study_group_id))
                    ->filter(static fn ($g): bool => $g instanceof StudyGroup)
                    ->sortBy('code')
                    ->values();

                if ($activeGroups->isNotEmpty()) {
                    $scenarioALevels[] = [
                        'level' => $level,
                        'groups' => $activeGroups,
                        'auto_tick' => $activeGroups->count() === 1,
                    ];
                }
            }
        }

        return view('academic::app.onboarding.academic-defaults', [
            'institutionData' => $institutionData,
            'curriculums' => InstitutionCurriculum::cases(),
            'isScenarioA' => $isScenarioA,
            'isComplete' => $isComplete,
            'scenarioALevels' => $scenarioALevels,
            'scenarioABranch' => $scenarioABranch,
        ]);
    }

    public function store(
        SaveAcademicOnboardingRequest $request,
        RunAcademicDefaultsOnboarding $action,
    ): RedirectResponse {
        $pairs = [];
        foreach ((array) $request->validated('class_pairs', []) as $encoded) {
            if (! is_string($encoded) || ! str_contains($encoded, '|')) {
                continue;
            }
            [$levelUuid, $groupUuid] = explode('|', $encoded, 2);
            $pairs[] = ['level_uuid' => trim($levelUuid), 'group_uuid' => trim($groupUuid)];
        }

        try {
            $result = $action->execute(
                institutionsInput: (array) $request->validated('institutions', []),
                selectedClassPairs: $pairs,
                sectionName: (string) ($request->validated('section_name') ?: 'A'),
                sectionCapacity: (int) ($request->validated('section_capacity') ?: 40),
                actorUserId: (int) $request->user()?->getAuthIdentifier(),
            );
        } catch (DomainRuleViolation $e) {
            return back()->withInput()->withErrors(['onboarding' => $e->translatedMessage()]);
        }

        return redirect()
            ->route('app.academic.onboarding.show')
            ->with('status', __(
                $result['completed'] ? 'academic::screens.onboarding.saved_complete' : 'academic::screens.onboarding.saved_progress',
                [
                    'classes' => $result['created_classes'],
                    'sections' => $result['created_sections'],
                ],
            ));
    }
}
