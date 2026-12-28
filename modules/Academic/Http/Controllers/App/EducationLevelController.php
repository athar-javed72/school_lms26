<?php

declare(strict_types=1);

namespace Modules\Academic\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Academic\Actions\CreateEducationLevel;
use Modules\Academic\Actions\DeactivateEducationLevel;
use Modules\Academic\Actions\DeleteEducationLevelProgression;
use Modules\Academic\Actions\ReorderEducationLevel;
use Modules\Academic\Actions\SaveEducationLevelProgression;
use Modules\Academic\Actions\UpdateEducationLevel;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Enums\EducationStage;
use Modules\Academic\Http\Requests\App\SaveEducationLevelRequest;
use Modules\Academic\Http\Requests\App\SaveProgressionRequest;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\EducationLevelProgression;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Rules\TenantExists;
use Modules\Organization\Models\Institution;

final class EducationLevelController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', EducationLevel::class);

        $user = $request->user();
        $institutions = $this->allowedInstitutions($user, 'academic.education_level.view');
        $selectedInstitution = $this->resolveSelectedInstitution(
            is_string($request->query('institution')) ? $request->query('institution') : null,
            $institutions,
        );

        $levels = EducationLevel::query()
            ->visibleTo($user, 'academic.education_level.view')
            ->when($selectedInstitution instanceof Institution, static fn ($q) => $q->where('institution_id', $selectedInstitution->id))
            ->when(! $selectedInstitution instanceof Institution, static fn ($q) => $q->whereRaw('1 = 0'))
            ->orderBy('display_order')
            ->orderBy('id')
            ->paginate(50)
            ->withQueryString();

        $levelIds = $levels->getCollection()->pluck('id')->all();

        $progressions = $levelIds !== []
            ? EducationLevelProgression::query()
                ->whereIn('from_level_id', $levelIds)
                ->with(['fromLevel.institution', 'toLevel.institution'])
                ->orderBy('from_level_id')
                ->orderBy('track')
                ->orderByDesc('is_default')
                ->get()
            : collect();

        $allLevels = EducationLevel::query()
            ->visibleTo($user, 'academic.education_level.view')
            ->with('institution')
            ->orderBy('institution_id')
            ->orderBy('display_order')
            ->get();

        $creatableInstitutions = $this->allowedInstitutions($user, 'academic.education_level.create');
        $creatableInstitutionIds = $creatableInstitutions->pluck('id')->all();
        $fromLevels = $allLevels
            ->filter(static fn (EducationLevel $lvl): bool => in_array((int) $lvl->institution_id, $creatableInstitutionIds, true))
            ->values();

        return view('academic::app.education-levels.index', [
            'institutions' => $institutions,
            'selectedInstitution' => $selectedInstitution,
            'canCreateInSelected' => $selectedInstitution instanceof Institution
                && ($user?->can('create', [EducationLevel::class, $selectedInstitution]) ?? false),
            'levels' => $levels,
            'allLevels' => $allLevels,
            'fromLevels' => $fromLevels,
            'progressions' => $progressions,
            'stages' => EducationStage::cases(),
            'tracks' => AcademicTrack::cases(),
        ]);
    }

    public function store(SaveEducationLevelRequest $request, CreateEducationLevel $action): RedirectResponse
    {
        /** @var Institution $institution */
        $institution = Institution::query()
            ->where('uuid', (string) $request->validated('institution_uuid'))
            ->firstOrFail();

        try {
            $level = $action->execute(
                institution: $institution,
                data: [
                    'code' => (string) $request->validated('code'),
                    'name' => (string) $request->validated('name'),
                    'name_ur' => (string) $request->validated('name_ur'),
                    'display_order' => (int) $request->validated('display_order'),
                    'stage' => EducationStage::from((string) $request->validated('stage')),
                    'track' => AcademicTrack::from((string) $request->validated('track')),
                    'grade_equivalent' => $request->validated('grade_equivalent') !== null ? (int) $request->validated('grade_equivalent') : null,
                    'is_external_exam_level' => $request->boolean('is_external_exam_level'),
                    'has_board_assessment' => $request->boolean('has_board_assessment'),
                    'student_login_default' => $request->boolean('student_login_default'),
                    'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
                ],
                actorUserId: (int) $request->user()?->getAuthIdentifier(),
                reason: $request->validated('reason'),
            );
        } catch (DomainRuleViolation $e) {
            return back()->withInput()->withErrors(['education_level' => $e->translatedMessage()]);
        }

        return redirect()
            ->route('app.academic.education_levels.index', ['institution' => $institution->uuid])
            ->with('status', __('academic::screens.levels.created', ['name' => $level->displayName()]));
    }

    public function update(SaveEducationLevelRequest $request, EducationLevel $level, UpdateEducationLevel $action): RedirectResponse
    {
        try {
            $action->execute(
                level: $level,
                data: [
                    'name' => (string) $request->validated('name'),
                    'name_ur' => (string) $request->validated('name_ur'),
                    'display_order' => (int) $request->validated('display_order'),
                    'stage' => EducationStage::from((string) $request->validated('stage')),
                    'track' => AcademicTrack::from((string) $request->validated('track')),
                    'grade_equivalent' => $request->validated('grade_equivalent') !== null ? (int) $request->validated('grade_equivalent') : null,
                    'is_external_exam_level' => $request->boolean('is_external_exam_level'),
                    'has_board_assessment' => $request->boolean('has_board_assessment'),
                    'student_login_default' => $request->boolean('student_login_default'),
                    'is_active' => $request->boolean('is_active'),
                ],
                actorUserId: (int) $request->user()?->getAuthIdentifier(),
                reason: $request->validated('reason'),
            );
        } catch (DomainRuleViolation $e) {
            return back()->withInput()->withErrors(['education_level' => $e->translatedMessage()]);
        }

        return redirect()
            ->route('app.academic.education_levels.index', ['institution' => $level->institution?->uuid])
            ->with('status', __('academic::screens.levels.updated'));
    }

    public function move(Request $request, EducationLevel $level, ReorderEducationLevel $action): RedirectResponse
    {
        $this->authorize('update', $level);
        $direction = $request->input('direction') === 'up' ? 'up' : 'down';

        $action->execute($level, $direction, (int) $request->user()?->getAuthIdentifier());

        return redirect()
            ->route('app.academic.education_levels.index', ['institution' => $level->institution?->uuid])
            ->with('status', __('academic::screens.levels.reordered'));
    }

    public function deactivate(Request $request, EducationLevel $level, DeactivateEducationLevel $action): RedirectResponse
    {
        $this->authorize('delete', $level);

        try {
            $action->execute(
                level: $level,
                actorUserId: (int) $request->user()?->getAuthIdentifier(),
                reason: is_string($request->input('reason')) ? $request->input('reason') : null,
            );
        } catch (DomainRuleViolation $e) {
            return back()->withErrors(['education_level' => $e->translatedMessage()]);
        }

        return redirect()
            ->route('app.academic.education_levels.index', ['institution' => $level->institution?->uuid])
            ->with('status', __('academic::screens.levels.deactivated'));
    }

    public function storeProgression(SaveProgressionRequest $request, SaveEducationLevelProgression $action): RedirectResponse
    {
        /** @var EducationLevel $from */
        $from = EducationLevel::query()->where('uuid', (string) $request->validated('from_level_uuid'))->firstOrFail();
        /** @var EducationLevel $to */
        $to = EducationLevel::query()->where('uuid', (string) $request->validated('to_level_uuid'))->firstOrFail();

        try {
            $action->execute(
                fromLevel: $from,
                toLevel: $to,
                track: AcademicTrack::from((string) $request->validated('track')),
                isDefault: $request->boolean('is_default'),
                actorUserId: (int) $request->user()?->getAuthIdentifier(),
            );
        } catch (DomainRuleViolation $e) {
            return back()->withInput()->withErrors(['progression' => $e->translatedMessage()]);
        }

        return redirect()
            ->route('app.academic.education_levels.index', ['institution' => $from->institution?->uuid])
            ->with('status', __('academic::screens.progressions.saved'));
    }

    public function destroyProgression(Request $request, DeleteEducationLevelProgression $action): RedirectResponse
    {
        $data = $request->validate([
            'from_level_uuid' => ['required', 'string', new TenantExists(EducationLevel::class)],
            'to_level_uuid' => ['required', 'string', new TenantExists(EducationLevel::class)],
        ]);

        /** @var EducationLevel $from */
        $from = EducationLevel::query()->where('uuid', $data['from_level_uuid'])->firstOrFail();
        $this->authorize('delete', $from);
        /** @var EducationLevel $to */
        $to = EducationLevel::query()->where('uuid', $data['to_level_uuid'])->firstOrFail();

        $action->execute($from, $to, (int) $request->user()?->getAuthIdentifier());

        return redirect()
            ->route('app.academic.education_levels.index', ['institution' => $from->institution?->uuid])
            ->with('status', __('academic::screens.progressions.deleted'));
    }
}
