<?php

declare(strict_types=1);

namespace Modules\Academic\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Academic\Actions\CreateTeachingGroup;
use Modules\Academic\Actions\DeactivateTeachingGroup;
use Modules\Academic\Actions\ReactivateTeachingGroup;
use Modules\Academic\Actions\UpdateTeachingGroup;
use Modules\Academic\Contracts\CurrentSessionResolver;
use Modules\Academic\Contracts\SessionStateGuard;
use Modules\Academic\Http\Requests\App\StoreTeachingGroupRequest;
use Modules\Academic\Http\Requests\App\UpdateTeachingGroupRequest;
use Modules\Academic\Models\AcademicClass;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\Subject;
use Modules\Academic\Models\TeachingGroup;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Institution;
use Modules\Organization\Models\Room;

final class TeachingGroupController extends Controller
{
    public function index(
        Request $request,
        CurrentSessionResolver $sessionResolver,
        SessionStateGuard $sessionState,
    ): View {
        $this->authorize('viewAny', TeachingGroup::class);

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

        $query = TeachingGroup::query()
            ->visibleTo($user, 'academic.teaching_group.view')
            ->forActiveBranch()
            ->with(['branch', 'academicClass.educationLevel', 'academicClass.studyGroup', 'academicSession', 'subject', 'room'])
            ->orderBy('name');

        if ($selectedSession instanceof AcademicSession) {
            $query->where('academic_session_id', $selectedSession->id);
        }

        $groups = $query->paginate(25)->withQueryString();

        $classes = $activeBranch instanceof Branch && $selectedSession instanceof AcademicSession
            ? AcademicClass::query()
                ->where('branch_id', $activeBranch->id)
                ->where('academic_session_id', $selectedSession->id)
                ->where('is_active', true)
                ->with(['classSubjects.subject'])
                ->orderBy('display_order')
                ->get()
            : collect();

        $rooms = $activeBranch instanceof Branch
            ? Room::query()->where('branch_id', $activeBranch->id)->where('is_active', true)->orderBy('code')->get()
            : collect();

        return view('academic::app.teaching-groups.index', [
            'groups' => $groups,
            'classes' => $classes,
            'rooms' => $rooms,
            'selectedSession' => $selectedSession,
            'showBranchColumn' => $isAllBranches && ! $isSingleBranch,
            'isAllBranches' => $isAllBranches,
            'canCreate' => ! $isAllBranches
                && $selectedSession instanceof AcademicSession
                && $sessionState->canCreateOrReactivate($selectedSession)
                && ($user?->can('create', TeachingGroup::class) ?? false),
        ]);
    }

    public function store(StoreTeachingGroupRequest $request, AcademicClass $academicClass, CreateTeachingGroup $action): RedirectResponse
    {
        /** @var Subject $subject */
        $subject = Subject::query()->where('uuid', (string) $request->validated('subject_uuid'))->firstOrFail();
        $room = $request->validated('room_uuid')
            ? Room::query()->where('uuid', (string) $request->validated('room_uuid'))->first()
            : null;

        try {
            $group = $action->execute(
                class: $academicClass,
                subject: $subject,
                data: [
                    'name' => (string) $request->validated('name'),
                    'capacity' => $request->validated('capacity') !== null ? (int) $request->validated('capacity') : null,
                    'room' => $room,
                ],
                actorUserId: (int) $request->user()?->getAuthIdentifier(),
                reason: $request->validated('reason'),
            );
        } catch (DomainRuleViolation $e) {
            return back()->withInput()->withErrors(['teaching_group' => $e->translatedMessage()]);
        }

        return redirect()
            ->route('app.academic.teaching_groups.show', $group)
            ->with('status', __('academic::screens.teaching_groups.created', ['name' => $group->name]));
    }

    public function show(TeachingGroup $teachingGroup, SessionStateGuard $sessionState): View
    {
        $this->authorize('view', $teachingGroup);

        $teachingGroup->load(['branch', 'academicClass', 'academicSession', 'subject', 'room']);
        $session = $teachingGroup->academicSession;
        $rooms = Room::query()
            ->where('branch_id', $teachingGroup->branch_id)
            ->where('is_active', true)
            ->orderBy('code')
            ->get();

        return view('academic::app.teaching-groups.show', [
            'teachingGroup' => $teachingGroup,
            'session' => $session,
            'rooms' => $rooms,
            'canEdit' => $session instanceof AcademicSession && $sessionState->canEdit($session) && ! Tenancy::current()->isAllBranchesMode(),
            'canReactivate' => $session instanceof AcademicSession && $sessionState->canCreateOrReactivate($session) && ! Tenancy::current()->isAllBranchesMode(),
            'editBlockedReason' => $session instanceof AcademicSession ? $sessionState->editBlockedReason($session) : null,
        ]);
    }

    public function update(UpdateTeachingGroupRequest $request, TeachingGroup $teachingGroup, UpdateTeachingGroup $action): RedirectResponse
    {
        $room = $request->validated('room_uuid')
            ? Room::query()->where('uuid', (string) $request->validated('room_uuid'))->first()
            : null;

        try {
            $action->execute(
                teachingGroup: $teachingGroup,
                data: [
                    'name' => (string) $request->validated('name'),
                    'capacity' => $request->validated('capacity') !== null ? (int) $request->validated('capacity') : null,
                    'room' => $room,
                ],
                actorUserId: (int) $request->user()?->getAuthIdentifier(),
                reason: $request->validated('reason'),
            );
        } catch (DomainRuleViolation $e) {
            return back()->withInput()->withErrors(['teaching_group' => $e->translatedMessage()]);
        }

        return redirect()
            ->route('app.academic.teaching_groups.show', $teachingGroup)
            ->with('status', __('academic::screens.teaching_groups.updated'));
    }

    public function deactivate(Request $request, TeachingGroup $teachingGroup, DeactivateTeachingGroup $action): RedirectResponse
    {
        $this->authorize('delete', $teachingGroup);

        try {
            $action->execute(
                teachingGroup: $teachingGroup,
                actorUserId: (int) $request->user()?->getAuthIdentifier(),
                reason: is_string($request->input('reason')) ? $request->input('reason') : null,
            );
        } catch (DomainRuleViolation $e) {
            return back()->withErrors(['teaching_group' => $e->translatedMessage()]);
        }

        return redirect()
            ->route('app.academic.teaching_groups.show', $teachingGroup)
            ->with('status', __('academic::screens.teaching_groups.deactivated'));
    }

    public function reactivate(Request $request, TeachingGroup $teachingGroup, ReactivateTeachingGroup $action): RedirectResponse
    {
        $this->authorize('delete', $teachingGroup);

        try {
            $action->execute(
                teachingGroup: $teachingGroup,
                actorUserId: (int) $request->user()?->getAuthIdentifier(),
                reason: is_string($request->input('reason')) ? $request->input('reason') : null,
            );
        } catch (DomainRuleViolation $e) {
            return back()->withErrors(['teaching_group' => $e->translatedMessage()]);
        }

        return redirect()
            ->route('app.academic.teaching_groups.show', $teachingGroup)
            ->with('status', __('academic::screens.teaching_groups.reactivated'));
    }
}
