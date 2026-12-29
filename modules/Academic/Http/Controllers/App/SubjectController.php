<?php

declare(strict_types=1);

namespace Modules\Academic\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Academic\Actions\CreateSubject;
use Modules\Academic\Actions\DeactivateSubject;
use Modules\Academic\Actions\UpdateSubject;
use Modules\Academic\Enums\SubjectType;
use Modules\Academic\Http\Requests\App\SaveSubjectRequest;
use Modules\Academic\Models\Subject;
use Modules\Academic\Services\SubjectComponentsValidator;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Organization\Models\Department;
use Modules\Organization\Models\Institution;

final class SubjectController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Subject::class);

        $user = $request->user();
        $institutions = $this->allowedInstitutions($user, 'academic.subject.view');
        $selectedInstitution = $this->resolveSelectedInstitution(
            is_string($request->query('institution')) ? $request->query('institution') : null,
            $institutions,
        );
        $search = trim((string) $request->query('search', ''));
        $typeFilter = SubjectType::tryFrom((string) $request->query('type', ''));

        $query = Subject::query()
            ->visibleTo($user, 'academic.subject.view')
            ->with('department')
            ->when($selectedInstitution instanceof Institution, static fn ($q) => $q->where('institution_id', $selectedInstitution->id))
            ->when(! $selectedInstitution instanceof Institution, static fn ($q) => $q->whereRaw('1 = 0'))
            ->when($typeFilter instanceof SubjectType, static fn ($q) => $q->where('type', $typeFilter->value))
            ->when($search !== '', static function ($q) use ($search): void {
                $like = '%'.$search.'%';
                $q->where(static function ($inner) use ($like): void {
                    $inner->where('code', 'like', $like)
                        ->orWhere('name', 'like', $like)
                        ->orWhere('name_ur', 'like', $like);
                });
            })
            ->orderBy('code');

        $subjects = $query->paginate(25)->withQueryString();
        $departments = Department::query()->orderBy('name')->get();

        return view('academic::app.subjects.index', [
            'institutions' => $institutions,
            'selectedInstitution' => $selectedInstitution,
            'canCreateInSelected' => $selectedInstitution instanceof Institution
                && ($user?->can('create', [Subject::class, $selectedInstitution]) ?? false),
            'subjects' => $subjects,
            'departments' => $departments,
            'types' => SubjectType::cases(),
            'typeFilter' => $typeFilter,
            'search' => $search,
        ]);
    }

    public function store(
        SaveSubjectRequest $request,
        CreateSubject $action,
        SubjectComponentsValidator $componentsValidator,
    ): RedirectResponse {
        /** @var Institution $institution */
        $institution = Institution::query()
            ->where('uuid', (string) $request->validated('institution_uuid'))
            ->firstOrFail();

        $departmentId = null;
        $deptUuid = $request->validated('department_uuid');
        if (is_string($deptUuid) && $deptUuid !== '') {
            $departmentId = (int) Department::query()->where('uuid', $deptUuid)->firstOrFail()->id;
        }

        try {
            $components = $componentsValidator->parseInput((string) $request->validated('components_input'));

            $subject = $action->execute(
                institution: $institution,
                data: [
                    'code' => (string) $request->validated('code'),
                    'name' => (string) $request->validated('name'),
                    'name_ur' => (string) $request->validated('name_ur'),
                    'type' => SubjectType::from((string) $request->validated('type')),
                    'default_components' => $components,
                    'is_board_subject' => $request->boolean('is_board_subject'),
                    'department_id' => $departmentId,
                    'color' => $request->validated('color'),
                    'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
                ],
                actorUserId: (int) $request->user()?->getAuthIdentifier(),
                reason: $request->validated('reason'),
            );
        } catch (DomainRuleViolation $e) {
            return back()->withInput()->withErrors(['subject' => $e->translatedMessage()]);
        }

        return redirect()
            ->route('app.academic.subjects.index', ['institution' => $institution->uuid])
            ->with('status', __('academic::screens.subjects.created', ['name' => $subject->displayName()]));
    }

    public function update(
        SaveSubjectRequest $request,
        Subject $subject,
        UpdateSubject $action,
        SubjectComponentsValidator $componentsValidator,
    ): RedirectResponse {
        $departmentId = null;
        $deptUuid = $request->validated('department_uuid');
        if (is_string($deptUuid) && $deptUuid !== '') {
            $departmentId = (int) Department::query()->where('uuid', $deptUuid)->firstOrFail()->id;
        }

        try {
            $components = $componentsValidator->parseInput((string) $request->validated('components_input'));

            $action->execute(
                subject: $subject,
                data: [
                    'name' => (string) $request->validated('name'),
                    'name_ur' => (string) $request->validated('name_ur'),
                    'type' => SubjectType::from((string) $request->validated('type')),
                    'default_components' => $components,
                    'is_board_subject' => $request->boolean('is_board_subject'),
                    'department_id' => $departmentId,
                    'color' => $request->validated('color'),
                    'is_active' => $request->boolean('is_active'),
                ],
                actorUserId: (int) $request->user()?->getAuthIdentifier(),
                reason: $request->validated('reason'),
            );
        } catch (DomainRuleViolation $e) {
            return back()->withInput()->withErrors(['subject' => $e->translatedMessage()]);
        }

        return redirect()
            ->route('app.academic.subjects.index', ['institution' => $subject->institution?->uuid])
            ->with('status', __('academic::screens.subjects.updated'));
    }

    public function deactivate(Request $request, Subject $subject, DeactivateSubject $action): RedirectResponse
    {
        $this->authorize('delete', $subject);

        $action->execute(
            subject: $subject,
            actorUserId: (int) $request->user()?->getAuthIdentifier(),
            reason: is_string($request->input('reason')) ? $request->input('reason') : null,
        );

        return redirect()
            ->route('app.academic.subjects.index', ['institution' => $subject->institution?->uuid])
            ->with('status', __('academic::screens.subjects.deactivated'));
    }
}
