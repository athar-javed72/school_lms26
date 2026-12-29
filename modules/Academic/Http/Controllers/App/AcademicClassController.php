<?php

declare(strict_types=1);

namespace Modules\Academic\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Academic\Actions\CreateAcademicClass;
use Modules\Academic\Actions\DeactivateAcademicClass;
use Modules\Academic\Actions\ReactivateAcademicClass;
use Modules\Academic\Actions\UpdateAcademicClass;
use Modules\Academic\Contracts\CurrentSessionResolver;
use Modules\Academic\Contracts\SectionEnrollmentCounter;
use Modules\Academic\Contracts\SessionStateGuard;
use Modules\Academic\Http\Requests\App\StoreAcademicClassRequest;
use Modules\Academic\Http\Requests\App\UpdateAcademicClassRequest;
use Modules\Academic\Models\AcademicClass;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\StudyGroup;
use Modules\Academic\Models\TeachingGroup;
use Modules\Academic\Services\AcademicCompatibilityValidator;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Institution;
use Modules\Organization\Models\Room;
use Modules\Organization\Models\Shift;

final class AcademicClassController extends Controller
{
    public function index(
        Request $request,
        CurrentSessionResolver $sessionResolver,
        SectionEnrollmentCounter $enrollmentCounter,
        SessionStateGuard $sessionState,
    ): View {
        $this->authorize('viewAny', AcademicClass::class);

        $user = $request->user();
        $context = Tenancy::current();
        $isAllBranches = $context->isAllBranchesMode();
        $isSingleBranch = Branch::query()->count() <= 1;
        $activeBranch = $context->activeBranchId !== null ? Branch::query()->find($context->activeBranchId) : null;
        $institution = $activeBranch instanceof Branch ? Institution::query()->find($activeBranch->institution_id) : null;

        $selectedSession = null;
        $sessionUuid = is_string($request->query('session')) ? $request->query('session') : null;
        if ($sessionUuid !== null && $sessionUuid !== '') {
            $selectedSession = AcademicSession::query()->where('uuid', $sessionUuid)->first();
        } elseif ($institution instanceof Institution) {
            $selectedSession = $sessionResolver->currentForInstitution($institution);
        }

        $query = AcademicClass::query()
            ->visibleTo($user, 'academic.class.view')
            ->forActiveBranch()
            ->with(['branch', 'academicSession', 'educationLevel', 'studyGroup'])
            ->withCount([
                'sections as active_sections_count' => static fn ($q) => $q->where('is_active', true),
                'classSubjects as class_subjects_count',
                'teachingGroups as active_teaching_groups_count' => static fn ($q) => $q->where('is_active', true),
            ])
            ->orderBy('display_order')
            ->orderBy('name');

        if ($selectedSession instanceof AcademicSession) {
            $query->where('academic_session_id', $selectedSession->id);
        } elseif ($isAllBranches) {
            $currentIds = array_values(array_filter(array_map(
                static fn (?AcademicSession $s): ?int => $s?->id,
                $sessionResolver->currentByInstitution(),
            )));
            if ($currentIds !== []) {
                $query->whereIn('academic_session_id', $currentIds);
            }
        }

        $classes = $query->paginate(25)->withQueryString();

        $sectionIds = Section::query()
            ->whereIn('academic_class_id', $classes->getCollection()->pluck('id'))
            ->where('is_active', true)
            ->get(['id', 'academic_class_id']);
        $counts = $enrollmentCounter->countActiveMany($sectionIds->pluck('id')->map(static fn ($id): int => (int) $id)->all());
        $strengthByClass = [];
        foreach ($sectionIds as $sec) {
            $cid = (int) $sec->academic_class_id;
            $strengthByClass[$cid] = ($strengthByClass[$cid] ?? 0) + ($counts[(int) $sec->id] ?? 0);
        }

        $sessions = $institution instanceof Institution
            ? AcademicSession::query()->where('institution_id', $institution->id)->orderByDesc('starts_on')->get()
            : AcademicSession::query()->visibleTo($user, 'academic.session.view')->orderByDesc('starts_on')->get();

        $levels = $institution instanceof Institution
            ? EducationLevel::query()->where('institution_id', $institution->id)->where('is_active', true)->orderBy('display_order')->get()
            : collect();
        $groups = $institution instanceof Institution
            ? StudyGroup::query()->where('institution_id', $institution->id)->where('is_active', true)->orderBy('code')->get()
            : collect();

        $canCreateInSession = ! $isAllBranches
            && $selectedSession instanceof AcademicSession
            && $sessionState->canCreateOrReactivate($selectedSession)
            && ($user?->can('create', AcademicClass::class) ?? false);

        return view('academic::app.classes.index', [
            'classes' => $classes,
            'strengthByClass' => $strengthByClass,
            'sessions' => $sessions,
            'selectedSession' => $selectedSession,
            'activeBranch' => $activeBranch,
            'showBranchColumn' => $isAllBranches && ! $isSingleBranch,
            'isAllBranches' => $isAllBranches,
            'levels' => $levels,
            'groups' => $groups,
            'canCreateInSession' => $canCreateInSession,
            'sessionState' => $selectedSession instanceof AcademicSession ? $selectedSession->status : null,
            'creationBlockedReason' => $selectedSession instanceof AcademicSession ? $sessionState->creationBlockedReason($selectedSession) : null,
        ]);
    }

    public function store(StoreAcademicClassRequest $request, CreateAcademicClass $action): RedirectResponse
    {
        $branchId = Tenancy::current()->activeBranchId;
        if ($branchId === null) {
            return back()->withInput()->withErrors(['class' => __('core::errors.select_branch_first')]);
        }

        /** @var Branch $branch */
        $branch = Branch::query()->findOrFail($branchId);
        /** @var AcademicSession $session */
        $session = AcademicSession::query()->where('uuid', (string) $request->validated('academic_session_uuid'))->firstOrFail();
        /** @var EducationLevel $level */
        $level = EducationLevel::query()->where('uuid', (string) $request->validated('education_level_uuid'))->firstOrFail();
        /** @var StudyGroup $group */
        $group = StudyGroup::query()->where('uuid', (string) $request->validated('study_group_uuid'))->firstOrFail();

        try {
            $class = $action->execute(
                branch: $branch,
                session: $session,
                level: $level,
                group: $group,
                data: [
                    'name' => $request->validated('name'),
                    'name_ur' => $request->validated('name_ur'),
                    'display_order' => $request->validated('display_order') !== null ? (int) $request->validated('display_order') : null,
                ],
                actorUserId: (int) $request->user()?->getAuthIdentifier(),
                reason: $request->validated('reason'),
            );
        } catch (DomainRuleViolation $e) {
            return back()->withInput()->withErrors(['class' => $e->translatedMessage()]);
        }

        return redirect()
            ->route('app.academic.classes.show', $class)
            ->with('status', __('academic::screens.classes.created', ['name' => $class->displayName()]));
    }

    public function show(
        Request $request,
        AcademicClass $academicClass,
        SessionStateGuard $sessionState,
        SectionEnrollmentCounter $enrollmentCounter,
        AcademicCompatibilityValidator $compatibility,
    ): View {
        $this->authorize('view', $academicClass);

        $user = $request->user();
        $academicClass->load(['branch', 'academicSession', 'educationLevel', 'studyGroup']);
        $session = $academicClass->academicSession;
        $branch = $academicClass->branch;

        $canViewSubjects = $user?->can('view', [ClassSubject::class, $academicClass]) ?? false;
        $canViewTeachingGroups = $user?->can('view', [TeachingGroup::class, $academicClass]) ?? false;

        $requestedTab = (string) $request->query('tab', 'sections');
        $allowedTabs = ['sections'];
        if ($canViewSubjects) {
            $allowedTabs[] = 'subjects';
        }
        if ($canViewTeachingGroups) {
            $allowedTabs[] = 'teaching_groups';
        }
        $activeTab = in_array($requestedTab, $allowedTabs, true) ? $requestedTab : 'sections';

        $sections = Section::query()
            ->where('academic_class_id', $academicClass->id)
            ->with(['shift', 'room'])
            ->orderBy('display_order')
            ->orderBy('name')
            ->get();

        $sectionStrengths = $enrollmentCounter->countActiveMany(
            $sections->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
        );

        $classSubjects = $canViewSubjects
            ? ClassSubject::query()
                ->where('academic_class_id', $academicClass->id)
                ->with('subject')
                ->orderBy('id')
                ->get()
            : collect();

        $teachingGroups = $canViewTeachingGroups
            ? TeachingGroup::query()
                ->where('academic_class_id', $academicClass->id)
                ->with(['subject', 'room'])
                ->orderBy('name')
                ->get()
            : collect();

        $shifts = $branch instanceof Branch
            ? Shift::query()->where('branch_id', $branch->id)->orderByDesc('is_default')->orderBy('name')->get()
            : collect();
        $rooms = $branch instanceof Branch
            ? Room::query()->where('branch_id', $branch->id)->where('is_active', true)->orderBy('code')->get()
            : collect();
        $availableWings = $branch instanceof Branch ? $compatibility->availableWings($branch) : [];

        return view('academic::app.classes.show', [
            'academicClass' => $academicClass,
            'session' => $session,
            'branch' => $branch,
            'activeTab' => $activeTab,
            'canViewSubjects' => $canViewSubjects,
            'canViewTeachingGroups' => $canViewTeachingGroups,
            'sections' => $sections,
            'sectionStrengths' => $sectionStrengths,
            'classSubjects' => $classSubjects,
            'teachingGroups' => $teachingGroups,
            'shifts' => $shifts,
            'rooms' => $rooms,
            'availableWings' => $availableWings,
            'activeSectionsCount' => $sections->where('is_active', true)->count(),
            'activeTeachingGroupsCount' => $teachingGroups->where('is_active', true)->count(),
            'canCreate' => $session instanceof AcademicSession && $sessionState->canCreateOrReactivate($session) && ! Tenancy::current()->isAllBranchesMode(),
            'canEdit' => $session instanceof AcademicSession && $sessionState->canEdit($session) && ! Tenancy::current()->isAllBranchesMode(),
            'creationBlockedReason' => $session instanceof AcademicSession ? $sessionState->creationBlockedReason($session) : null,
            'editBlockedReason' => $session instanceof AcademicSession ? $sessionState->editBlockedReason($session) : null,
        ]);
    }

    public function update(UpdateAcademicClassRequest $request, AcademicClass $academicClass, UpdateAcademicClass $action): RedirectResponse
    {
        try {
            $action->execute(
                class: $academicClass,
                data: [
                    'name' => (string) $request->validated('name'),
                    'name_ur' => (string) $request->validated('name_ur'),
                    'display_order' => $request->validated('display_order') !== null ? (int) $request->validated('display_order') : null,
                ],
                actorUserId: (int) $request->user()?->getAuthIdentifier(),
                reason: $request->validated('reason'),
            );
        } catch (DomainRuleViolation $e) {
            return back()->withInput()->withErrors(['class' => $e->translatedMessage()]);
        }

        return redirect()
            ->route('app.academic.classes.show', $academicClass)
            ->with('status', __('academic::screens.classes.updated'));
    }

    public function deactivate(Request $request, AcademicClass $academicClass, DeactivateAcademicClass $action): RedirectResponse
    {
        $this->authorize('delete', $academicClass);

        try {
            $action->execute(
                class: $academicClass,
                actorUserId: (int) $request->user()?->getAuthIdentifier(),
                reason: is_string($request->input('reason')) ? $request->input('reason') : null,
            );
        } catch (DomainRuleViolation $e) {
            return back()->withErrors(['class' => $e->translatedMessage()]);
        }

        return redirect()
            ->route('app.academic.classes.show', $academicClass)
            ->with('status', __('academic::screens.classes.deactivated'));
    }

    public function reactivate(Request $request, AcademicClass $academicClass, ReactivateAcademicClass $action): RedirectResponse
    {
        $this->authorize('delete', $academicClass);

        try {
            $action->execute(
                class: $academicClass,
                actorUserId: (int) $request->user()?->getAuthIdentifier(),
                reason: is_string($request->input('reason')) ? $request->input('reason') : null,
            );
        } catch (DomainRuleViolation $e) {
            return back()->withErrors(['class' => $e->translatedMessage()]);
        }

        return redirect()
            ->route('app.academic.classes.show', $academicClass)
            ->with('status', __('academic::screens.classes.reactivated'));
    }
}
