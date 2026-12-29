<?php

declare(strict_types=1);

namespace Modules\Academic\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Academic\Actions\UpdateClassSubjects;
use Modules\Academic\Contracts\SessionStateGuard;
use Modules\Academic\Enums\SubjectRequirement;
use Modules\Academic\Enums\TargetQualification;
use Modules\Academic\Http\Requests\App\StoreClassSubjectRequest;
use Modules\Academic\Http\Requests\App\UpdateClassSubjectRequest;
use Modules\Academic\Models\AcademicClass;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\StudyGroupElectiveBucket;
use Modules\Academic\Models\Subject;
use Modules\Academic\Services\SubjectComponentsValidator;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;

final class ClassSubjectController extends Controller
{
    public function edit(AcademicClass $academicClass, SessionStateGuard $sessionState): View
    {
        $this->authorize('update', [ClassSubject::class, $academicClass]);

        $academicClass->load(['branch', 'academicSession', 'educationLevel', 'studyGroup']);
        $session = $academicClass->academicSession;
        $level = $academicClass->educationLevel;

        $classSubjects = ClassSubject::query()
            ->where('academic_class_id', $academicClass->id)
            ->with('subject')
            ->orderBy('id')
            ->get();

        $existingSubjectIds = $classSubjects->pluck('subject_id')->all();
        $availableSubjects = $level !== null
            ? Subject::query()
                ->where('institution_id', $level->institution_id)
                ->where('is_active', true)
                ->whereNotIn('id', $existingSubjectIds)
                ->orderBy('code')
                ->get()
            : collect();

        $buckets = StudyGroupElectiveBucket::query()
            ->where('study_group_id', $academicClass->study_group_id)
            ->where('education_level_id', $academicClass->education_level_id)
            ->orderBy('bucket_code')
            ->get();

        return view('academic::app.class-subjects.edit', [
            'academicClass' => $academicClass,
            'session' => $session,
            'classSubjects' => $classSubjects,
            'availableSubjects' => $availableSubjects,
            'buckets' => $buckets,
            'requirements' => SubjectRequirement::cases(),
            'qualifications' => TargetQualification::cases(),
            'canCreate' => $session instanceof AcademicSession && $sessionState->canCreateOrReactivate($session) && ! Tenancy::current()->isAllBranchesMode(),
            'canEdit' => $session instanceof AcademicSession && $sessionState->canEdit($session) && ! Tenancy::current()->isAllBranchesMode(),
            'editBlockedReason' => $session instanceof AcademicSession ? $sessionState->editBlockedReason($session) : null,
            'creationBlockedReason' => $session instanceof AcademicSession ? $sessionState->creationBlockedReason($session) : null,
        ]);
    }

    public function store(
        StoreClassSubjectRequest $request,
        AcademicClass $academicClass,
        UpdateClassSubjects $action,
        SubjectComponentsValidator $componentsValidator,
    ): RedirectResponse {
        /** @var Subject $subject */
        $subject = Subject::query()->where('uuid', (string) $request->validated('subject_uuid'))->firstOrFail();

        try {
            $componentsRaw = $request->validated('components_input');
            $components = is_string($componentsRaw) && $componentsRaw !== ''
                ? $componentsValidator->parseInput($componentsRaw)
                : null;
            $qualRaw = $request->validated('qualification');

            $action->add(
                class: $academicClass,
                subject: $subject,
                data: [
                    'requirement' => SubjectRequirement::from((string) $request->validated('requirement')),
                    'alternative_set' => $request->validated('alternative_set'),
                    'elective_bucket' => $request->validated('elective_bucket'),
                    'periods_per_week' => (int) $request->validated('periods_per_week'),
                    'components' => $components,
                    'qualification' => is_string($qualRaw) && $qualRaw !== '' ? TargetQualification::from($qualRaw) : null,
                ],
                actorUserId: (int) $request->user()?->getAuthIdentifier(),
                reason: $request->validated('reason'),
            );
        } catch (DomainRuleViolation $e) {
            return back()->withInput()->withErrors(['class_subject' => $e->translatedMessage()]);
        }

        return redirect()
            ->route('app.academic.class_subjects.edit', $academicClass)
            ->with('status', __('academic::screens.class_subjects.added'));
    }

    public function update(
        UpdateClassSubjectRequest $request,
        AcademicClass $academicClass,
        Subject $subject,
        UpdateClassSubjects $action,
        SubjectComponentsValidator $componentsValidator,
    ): RedirectResponse {
        $row = ClassSubject::query()
            ->where('academic_class_id', $academicClass->id)
            ->where('subject_id', $subject->id)
            ->firstOrFail();

        try {
            $components = $componentsValidator->parseInput((string) $request->validated('components_input'));
            $qualRaw = $request->validated('qualification');

            $action->update(
                classSubject: $row,
                data: [
                    'requirement' => SubjectRequirement::from((string) $request->validated('requirement')),
                    'alternative_set' => $request->validated('alternative_set'),
                    'elective_bucket' => $request->validated('elective_bucket'),
                    'periods_per_week' => (int) $request->validated('periods_per_week'),
                    'components' => $components,
                    'qualification' => is_string($qualRaw) && $qualRaw !== '' ? TargetQualification::from($qualRaw) : null,
                ],
                actorUserId: (int) $request->user()?->getAuthIdentifier(),
                reason: $request->validated('reason'),
            );
        } catch (DomainRuleViolation $e) {
            return back()->withInput()->withErrors(['class_subject' => $e->translatedMessage()]);
        }

        return redirect()
            ->route('app.academic.class_subjects.edit', $academicClass)
            ->with('status', __('academic::screens.class_subjects.updated'));
    }

    public function destroy(
        Request $request,
        AcademicClass $academicClass,
        Subject $subject,
        UpdateClassSubjects $action,
    ): RedirectResponse {
        $this->authorize('delete', [ClassSubject::class, $academicClass]);

        $row = ClassSubject::query()
            ->where('academic_class_id', $academicClass->id)
            ->where('subject_id', $subject->id)
            ->firstOrFail();

        try {
            $action->remove(
                classSubject: $row,
                actorUserId: (int) $request->user()?->getAuthIdentifier(),
                reason: is_string($request->input('reason')) ? $request->input('reason') : null,
            );
        } catch (DomainRuleViolation $e) {
            return back()->withErrors(['class_subject' => $e->translatedMessage()]);
        }

        return redirect()
            ->route('app.academic.class_subjects.edit', $academicClass)
            ->with('status', __('academic::screens.class_subjects.removed'));
    }
}
