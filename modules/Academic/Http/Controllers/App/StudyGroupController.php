<?php

declare(strict_types=1);

namespace Modules\Academic\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Academic\Actions\AttachStudyGroupLevel;
use Modules\Academic\Actions\CreateStudyGroup;
use Modules\Academic\Actions\DeleteStudyGroup;
use Modules\Academic\Actions\DeleteStudyGroupElectiveBucket;
use Modules\Academic\Actions\DetachStudyGroupLevel;
use Modules\Academic\Actions\RemoveStudyGroupSubject;
use Modules\Academic\Actions\SaveStudyGroupElectiveBucket;
use Modules\Academic\Actions\SaveStudyGroupSubject;
use Modules\Academic\Actions\UpdateStudyGroup;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Enums\SubjectRequirement;
use Modules\Academic\Enums\TargetQualification;
use Modules\Academic\Http\Requests\App\SaveElectiveBucketRequest;
use Modules\Academic\Http\Requests\App\SaveStudyGroupRequest;
use Modules\Academic\Http\Requests\App\SaveStudyGroupSubjectRequest;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\StudyGroup;
use Modules\Academic\Models\StudyGroupElectiveBucket;
use Modules\Academic\Models\StudyGroupLevel;
use Modules\Academic\Models\StudyGroupSubject;
use Modules\Academic\Models\Subject;
use Modules\Academic\Services\SubjectComponentsValidator;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Rules\TenantExists;
use Modules\Organization\Models\Institution;

final class StudyGroupController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', StudyGroup::class);

        $user = $request->user();
        $institutions = $this->allowedInstitutions($user, 'academic.study_group.view');
        $selectedInstitution = $this->resolveSelectedInstitution(
            is_string($request->query('institution')) ? $request->query('institution') : null,
            $institutions,
        );

        $groups = StudyGroup::query()
            ->visibleTo($user, 'academic.study_group.view')
            ->when($selectedInstitution instanceof Institution, static fn ($q) => $q->where('institution_id', $selectedInstitution->id))
            ->when(! $selectedInstitution instanceof Institution, static fn ($q) => $q->whereRaw('1 = 0'))
            ->orderByDesc('is_system')
            ->orderBy('code')
            ->paginate(25)
            ->withQueryString();

        $selectedGroupUuid = is_string($request->query('group')) ? $request->query('group') : null;
        /** @var StudyGroup|null $selectedGroup */
        $selectedGroup = $selectedGroupUuid !== null && $selectedGroupUuid !== ''
            ? $groups->getCollection()->firstWhere('uuid', $selectedGroupUuid)
                ?? StudyGroup::query()
                    ->visibleTo($user, 'academic.study_group.view')
                    ->when($selectedInstitution instanceof Institution, static fn ($q) => $q->where('institution_id', $selectedInstitution->id))
                    ->where('uuid', $selectedGroupUuid)
                    ->first()
            : $groups->getCollection()->first();

        $levels = $selectedInstitution instanceof Institution
            ? EducationLevel::query()
                ->where('institution_id', $selectedInstitution->id)
                ->orderBy('display_order')
                ->get()
            : collect();

        $subjects = $selectedInstitution instanceof Institution
            ? Subject::query()
                ->where('institution_id', $selectedInstitution->id)
                ->where('is_active', true)
                ->orderBy('code')
                ->get()
            : collect();

        $attachedLevels = collect();
        $bucketsByLevel = collect();
        $subjectsByLevel = collect();

        if ($selectedGroup instanceof StudyGroup) {
            $attachedLevels = StudyGroupLevel::query()
                ->where('study_group_id', $selectedGroup->id)
                ->with('educationLevel')
                ->get()
                ->pluck('educationLevel')
                ->filter()
                ->sortBy('display_order')
                ->values();

            $bucketsByLevel = StudyGroupElectiveBucket::query()
                ->where('study_group_id', $selectedGroup->id)
                ->orderBy('bucket_code')
                ->get()
                ->groupBy('education_level_id');

            $subjectsByLevel = StudyGroupSubject::query()
                ->where('study_group_id', $selectedGroup->id)
                ->with('subject')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->groupBy('education_level_id');
        }

        return view('academic::app.study-groups.index', [
            'institutions' => $institutions,
            'selectedInstitution' => $selectedInstitution,
            'canCreateInSelected' => $selectedInstitution instanceof Institution
                && ($user?->can('create', [StudyGroup::class, $selectedInstitution]) ?? false),
            'groups' => $groups,
            'selectedGroup' => $selectedGroup,
            'levels' => $levels,
            'subjects' => $subjects,
            'attachedLevels' => $attachedLevels,
            'bucketsByLevel' => $bucketsByLevel,
            'subjectsByLevel' => $subjectsByLevel,
            'tracks' => AcademicTrack::cases(),
            'requirements' => SubjectRequirement::cases(),
            'qualifications' => TargetQualification::cases(),
        ]);
    }

    public function store(SaveStudyGroupRequest $request, CreateStudyGroup $action): RedirectResponse
    {
        /** @var Institution $institution */
        $institution = Institution::query()
            ->where('uuid', (string) $request->validated('institution_uuid'))
            ->firstOrFail();

        try {
            $group = $action->execute(
                institution: $institution,
                data: [
                    'code' => (string) $request->validated('code'),
                    'name' => (string) $request->validated('name'),
                    'name_ur' => (string) $request->validated('name_ur'),
                    'short_name' => $request->validated('short_name'),
                    'short_name_ur' => $request->validated('short_name_ur'),
                    'track' => AcademicTrack::from((string) $request->validated('track')),
                    'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
                ],
                actorUserId: (int) $request->user()?->getAuthIdentifier(),
                reason: $request->validated('reason'),
            );
        } catch (DomainRuleViolation $e) {
            return back()->withInput()->withErrors(['study_group' => $e->translatedMessage()]);
        }

        return redirect()
            ->route('app.academic.study_groups.index', ['institution' => $institution->uuid, 'group' => $group->uuid])
            ->with('status', __('academic::screens.groups.created', ['name' => $group->displayName()]));
    }

    public function update(SaveStudyGroupRequest $request, StudyGroup $group, UpdateStudyGroup $action): RedirectResponse
    {
        $action->execute(
            group: $group,
            data: [
                'name' => (string) $request->validated('name'),
                'name_ur' => (string) $request->validated('name_ur'),
                'short_name' => $request->validated('short_name'),
                'short_name_ur' => $request->validated('short_name_ur'),
                'track' => AcademicTrack::from((string) $request->validated('track')),
                'is_active' => $request->boolean('is_active'),
            ],
            actorUserId: (int) $request->user()?->getAuthIdentifier(),
            reason: $request->validated('reason'),
        );

        return redirect()
            ->route('app.academic.study_groups.index', ['institution' => $group->institution?->uuid, 'group' => $group->uuid])
            ->with('status', __('academic::screens.groups.updated'));
    }

    public function destroy(Request $request, StudyGroup $group, DeleteStudyGroup $action): RedirectResponse
    {
        $this->authorize('delete', $group);

        try {
            $action->execute(
                group: $group,
                actorUserId: (int) $request->user()?->getAuthIdentifier(),
                reason: is_string($request->input('reason')) ? $request->input('reason') : null,
            );
        } catch (DomainRuleViolation $e) {
            return back()->withErrors(['study_group' => $e->translatedMessage()]);
        }

        return redirect()
            ->route('app.academic.study_groups.index', ['institution' => $group->institution?->uuid])
            ->with('status', __('academic::screens.groups.deleted'));
    }

    public function attachLevel(Request $request, StudyGroup $group, AttachStudyGroupLevel $action): RedirectResponse
    {
        $this->authorize('update', $group);

        $data = $request->validate([
            'education_level_uuid' => ['required', 'string', new TenantExists(EducationLevel::class)],
        ]);

        /** @var EducationLevel $level */
        $level = EducationLevel::query()->where('uuid', $data['education_level_uuid'])->firstOrFail();

        try {
            $action->execute($group, $level, (int) $request->user()?->getAuthIdentifier());
        } catch (DomainRuleViolation $e) {
            return back()->withErrors(['study_group' => $e->translatedMessage()]);
        }

        return redirect()
            ->route('app.academic.study_groups.index', ['institution' => $group->institution?->uuid, 'group' => $group->uuid])
            ->with('status', __('academic::screens.groups.level_attached'));
    }

    public function detachLevel(Request $request, StudyGroup $group, EducationLevel $level, DetachStudyGroupLevel $action): RedirectResponse
    {
        $this->authorize('update', $group);

        try {
            $action->execute($group, $level, (int) $request->user()?->getAuthIdentifier());
        } catch (DomainRuleViolation $e) {
            return back()->withErrors(['study_group' => $e->translatedMessage()]);
        }

        return redirect()
            ->route('app.academic.study_groups.index', ['institution' => $group->institution?->uuid, 'group' => $group->uuid])
            ->with('status', __('academic::screens.groups.level_detached'));
    }

    public function saveBucket(SaveElectiveBucketRequest $request, StudyGroup $group, SaveStudyGroupElectiveBucket $action): RedirectResponse
    {
        /** @var EducationLevel $level */
        $level = EducationLevel::query()->where('uuid', (string) $request->validated('education_level_uuid'))->firstOrFail();

        try {
            $action->execute(
                group: $group,
                level: $level,
                data: [
                    'bucket_code' => (string) $request->validated('bucket_code'),
                    'label' => (string) $request->validated('label'),
                    'label_ur' => $request->validated('label_ur'),
                    'min_choices' => (int) $request->validated('min_choices'),
                    'max_choices' => (int) $request->validated('max_choices'),
                    'timetable_block_label' => $request->validated('timetable_block_label'),
                ],
                actorUserId: (int) $request->user()?->getAuthIdentifier(),
            );
        } catch (DomainRuleViolation $e) {
            return back()->withInput()->withErrors(['bucket' => $e->translatedMessage()]);
        }

        return redirect()
            ->route('app.academic.study_groups.index', ['institution' => $group->institution?->uuid, 'group' => $group->uuid])
            ->with('status', __('academic::screens.groups.bucket_saved'));
    }

    public function destroyBucket(
        Request $request,
        StudyGroup $group,
        EducationLevel $level,
        string $bucketCode,
        DeleteStudyGroupElectiveBucket $action,
    ): RedirectResponse {
        $this->authorize('delete', $group);

        try {
            $action->execute($group, $level, $bucketCode, (int) $request->user()?->getAuthIdentifier());
        } catch (DomainRuleViolation $e) {
            return back()->withErrors(['bucket' => $e->translatedMessage()]);
        }

        return redirect()
            ->route('app.academic.study_groups.index', ['institution' => $group->institution?->uuid, 'group' => $group->uuid])
            ->with('status', __('academic::screens.groups.bucket_deleted'));
    }

    public function saveSubject(
        SaveStudyGroupSubjectRequest $request,
        StudyGroup $group,
        SaveStudyGroupSubject $action,
        SubjectComponentsValidator $componentsValidator,
    ): RedirectResponse {
        /** @var EducationLevel $level */
        $level = EducationLevel::query()->where('uuid', (string) $request->validated('education_level_uuid'))->firstOrFail();
        /** @var Subject $subject */
        $subject = Subject::query()->where('uuid', (string) $request->validated('subject_uuid'))->firstOrFail();

        try {
            $componentsRaw = $request->validated('components_input');
            $components = is_string($componentsRaw) && $componentsRaw !== ''
                ? $componentsValidator->parseInput($componentsRaw)
                : null;

            $qualRaw = $request->validated('default_qualification');

            $action->execute(
                group: $group,
                level: $level,
                subject: $subject,
                data: [
                    'requirement' => SubjectRequirement::from((string) $request->validated('requirement')),
                    'alternative_set' => $request->validated('alternative_set'),
                    'elective_bucket' => $request->validated('elective_bucket'),
                    'default_periods_per_week' => (int) $request->validated('default_periods_per_week'),
                    'default_components' => $components,
                    'default_qualification' => is_string($qualRaw) && $qualRaw !== '' ? TargetQualification::from($qualRaw) : null,
                    'sort_order' => $request->validated('sort_order') !== null ? (int) $request->validated('sort_order') : 100,
                ],
                actorUserId: (int) $request->user()?->getAuthIdentifier(),
            );
        } catch (DomainRuleViolation $e) {
            return back()->withInput()->withErrors(['mapping' => $e->translatedMessage()]);
        }

        return redirect()
            ->route('app.academic.study_groups.index', ['institution' => $group->institution?->uuid, 'group' => $group->uuid])
            ->with('status', __('academic::screens.groups.subject_saved'));
    }

    public function removeSubject(
        Request $request,
        StudyGroup $group,
        EducationLevel $level,
        Subject $subject,
        RemoveStudyGroupSubject $action,
    ): RedirectResponse {
        $this->authorize('update', $group);

        $action->execute($group, $level, $subject, (int) $request->user()?->getAuthIdentifier());

        return redirect()
            ->route('app.academic.study_groups.index', ['institution' => $group->institution?->uuid, 'group' => $group->uuid])
            ->with('status', __('academic::screens.groups.subject_removed'));
    }
}
