<?php

declare(strict_types=1);

namespace Modules\Academic\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Academic\Actions\CreateSection;
use Modules\Academic\Actions\DeactivateSection;
use Modules\Academic\Actions\ReactivateSection;
use Modules\Academic\Actions\UpdateSection;
use Modules\Academic\Contracts\CurrentSessionResolver;
use Modules\Academic\Contracts\SectionEnrollmentCounter;
use Modules\Academic\Contracts\SessionStateGuard;
use Modules\Academic\Enums\SectionWing;
use Modules\Academic\Http\Requests\App\StoreSectionRequest;
use Modules\Academic\Http\Requests\App\UpdateSectionRequest;
use Modules\Academic\Models\AcademicClass;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\Section;
use Modules\Academic\Services\AcademicCompatibilityValidator;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Institution;
use Modules\Organization\Models\Room;
use Modules\Organization\Models\Shift;

final class SectionController extends Controller
{
    public function index(
        Request $request,
        CurrentSessionResolver $sessionResolver,
        SectionEnrollmentCounter $enrollmentCounter,
        SessionStateGuard $sessionState,
        AcademicCompatibilityValidator $compatibility,
    ): View {
        $this->authorize('viewAny', Section::class);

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

        $query = Section::query()
            ->visibleTo($user, 'academic.section.view')
            ->forActiveBranch()
            ->with(['branch', 'academicClass.educationLevel', 'academicClass.studyGroup', 'academicSession', 'shift', 'room'])
            ->orderBy('academic_class_id')
            ->orderBy('display_order')
            ->orderBy('name');

        if ($selectedSession instanceof AcademicSession) {
            $query->where('academic_session_id', $selectedSession->id);
        }

        $sections = $query->paginate(25)->withQueryString();
        $strengths = $enrollmentCounter->countActiveMany(
            $sections->getCollection()->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
        );

        $classes = $activeBranch instanceof Branch && $selectedSession instanceof AcademicSession
            ? AcademicClass::query()
                ->where('branch_id', $activeBranch->id)
                ->where('academic_session_id', $selectedSession->id)
                ->where('is_active', true)
                ->orderBy('display_order')
                ->get()
            : collect();

        $shifts = $activeBranch instanceof Branch
            ? Shift::query()->where('branch_id', $activeBranch->id)->orderByDesc('is_default')->orderBy('name')->get()
            : collect();
        $rooms = $activeBranch instanceof Branch
            ? Room::query()->where('branch_id', $activeBranch->id)->where('is_active', true)->orderBy('code')->get()
            : collect();
        $availableWings = $activeBranch instanceof Branch ? $compatibility->availableWings($activeBranch) : [];

        return view('academic::app.sections.index', [
            'sections' => $sections,
            'strengths' => $strengths,
            'classes' => $classes,
            'selectedSession' => $selectedSession,
            'showBranchColumn' => $isAllBranches && ! $isSingleBranch,
            'isAllBranches' => $isAllBranches,
            'shifts' => $shifts,
            'rooms' => $rooms,
            'availableWings' => $availableWings,
            'canCreate' => ! $isAllBranches
                && $selectedSession instanceof AcademicSession
                && $sessionState->canCreateOrReactivate($selectedSession)
                && ($user?->can('create', Section::class) ?? false),
            'canEdit' => ! $isAllBranches
                && (! $selectedSession instanceof AcademicSession || $sessionState->canEdit($selectedSession)),
        ]);
    }

    public function store(StoreSectionRequest $request, AcademicClass $academicClass, CreateSection $action): RedirectResponse
    {
        $shift = $request->validated('shift_uuid')
            ? Shift::query()->where('uuid', (string) $request->validated('shift_uuid'))->first()
            : null;
        $room = $request->validated('room_uuid')
            ? Room::query()->where('uuid', (string) $request->validated('room_uuid'))->first()
            : null;
        $wing = $request->validated('wing')
            ? SectionWing::from((string) $request->validated('wing'))
            : null;

        try {
            $section = $action->execute(
                class: $academicClass,
                data: [
                    'name' => (string) $request->validated('name'),
                    'capacity' => (int) $request->validated('capacity'),
                    'shift' => $shift,
                    'wing' => $wing,
                    'room' => $room,
                    'display_order' => $request->validated('display_order') !== null ? (int) $request->validated('display_order') : null,
                ],
                actorUserId: (int) $request->user()?->getAuthIdentifier(),
                reason: $request->validated('reason'),
            );
        } catch (DomainRuleViolation $e) {
            return back()->withInput()->withErrors(['section' => $e->translatedMessage()]);
        }

        return redirect()
            ->route('app.academic.classes.show', ['academicClass' => $academicClass, 'tab' => 'sections'])
            ->with('status', __('academic::screens.sections.created', ['name' => $section->name]));
    }

    public function update(UpdateSectionRequest $request, Section $section, UpdateSection $action): RedirectResponse
    {
        $shift = $request->validated('shift_uuid')
            ? Shift::query()->where('uuid', (string) $request->validated('shift_uuid'))->first()
            : null;
        $room = $request->validated('room_uuid')
            ? Room::query()->where('uuid', (string) $request->validated('room_uuid'))->first()
            : null;
        $wing = $request->validated('wing')
            ? SectionWing::from((string) $request->validated('wing'))
            : null;

        try {
            $action->execute(
                section: $section,
                data: [
                    'name' => (string) $request->validated('name'),
                    'capacity' => (int) $request->validated('capacity'),
                    'shift' => $shift,
                    'wing' => $wing,
                    'room' => $room,
                    'display_order' => $request->validated('display_order') !== null ? (int) $request->validated('display_order') : null,
                ],
                actorUserId: (int) $request->user()?->getAuthIdentifier(),
                reason: $request->validated('reason'),
            );
        } catch (DomainRuleViolation $e) {
            return back()->withInput()->withErrors(['section' => $e->translatedMessage()]);
        }

        return back()->with('status', __('academic::screens.sections.updated'));
    }

    public function deactivate(Request $request, Section $section, DeactivateSection $action): RedirectResponse
    {
        $this->authorize('delete', $section);

        try {
            $action->execute(
                section: $section,
                actorUserId: (int) $request->user()?->getAuthIdentifier(),
                reason: is_string($request->input('reason')) ? $request->input('reason') : null,
            );
        } catch (DomainRuleViolation $e) {
            return back()->withErrors(['section' => $e->translatedMessage()]);
        }

        return back()->with('status', __('academic::screens.sections.deactivated'));
    }

    public function reactivate(Request $request, Section $section, ReactivateSection $action): RedirectResponse
    {
        $this->authorize('delete', $section);

        try {
            $action->execute(
                section: $section,
                actorUserId: (int) $request->user()?->getAuthIdentifier(),
                reason: is_string($request->input('reason')) ? $request->input('reason') : null,
            );
        } catch (DomainRuleViolation $e) {
            return back()->withErrors(['section' => $e->translatedMessage()]);
        }

        return back()->with('status', __('academic::screens.sections.reactivated'));
    }
}
