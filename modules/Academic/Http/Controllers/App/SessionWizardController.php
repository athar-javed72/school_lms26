<?php

declare(strict_types=1);

namespace Modules\Academic\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Academic\Actions\CreateSession;
use Modules\Academic\Actions\StartSessionCopyWizard;
use Modules\Academic\Contracts\SessionCopyStepRegistry;
use Modules\Academic\Contributions\ClassesAndSectionsCopyStep;
use Modules\Academic\Contributions\ClassSubjectsCopyStep;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Enums\SessionStatus;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Services\AcademicCompatibilityValidator;
use Modules\Academic\Services\SessionCopyPreviewBuilder;
use Modules\Academic\Services\SessionDefaultsResolver;
use Modules\Core\Contracts\Authorization\PermissionChecker;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Rules\TenantExists;
use Modules\Organization\Enums\BranchStatus;
use Modules\Organization\Enums\InstitutionCurriculum;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Institution;

final class SessionWizardController extends Controller
{
    public function show(
        Request $request,
        SessionCopyStepRegistry $stepRegistry,
        SessionCopyPreviewBuilder $previewBuilder,
        SessionDefaultsResolver $defaultsResolver,
        AcademicCompatibilityValidator $compatibility,
        PermissionChecker $permissions,
    ): View {
        $this->authorize('create', AcademicSession::class);

        $user = $request->user();
        $institutions = $this->allowedInstitutions($user, 'academic.session.create');
        $selectedInstitution = $this->resolveSelectedInstitution(
            is_string($request->query('institution')) ? $request->query('institution') : null,
            $institutions,
        );

        $step = max(1, min(3, (int) $request->query('step', 1)));
        $sourceUuid = is_string($request->query('source')) ? $request->query('source') : null;
        $targetUuid = is_string($request->query('target')) ? $request->query('target') : null;

        $sessions = $selectedInstitution instanceof Institution
            ? AcademicSession::query()
                ->where('institution_id', $selectedInstitution->id)
                ->orderByDesc('starts_on')
                ->get()
            : collect();

        $planningSessions = $sessions->where('status', SessionStatus::Planning)->values();
        /** @var AcademicSession|null $source */
        $source = $sourceUuid ? $sessions->firstWhere('uuid', $sourceUuid) : null;
        /** @var AcademicSession|null $target */
        $target = $targetUuid ? $sessions->firstWhere('uuid', $targetUuid) : $planningSessions->first();

        if ($target instanceof AcademicSession && ! $source instanceof AcademicSession) {
            $source = $sessions->first(
                static fn (AcademicSession $s): bool => $s->id !== $target->id && $compatibility->tracksCompatible($target->track, $s->track),
            );
        }

        $eligibleBranches = collect();
        if ($selectedInstitution instanceof Institution && $user !== null) {
            $eligibleBranches = Branch::query()
                ->where('institution_id', $selectedInstitution->id)
                ->where('status', BranchStatus::Active->value)
                ->orderBy('name')
                ->get()
                ->filter(static fn (Branch $branch): bool => $permissions->can($user, 'academic.class.create', (int) $branch->id)
                    && $permissions->can($user, 'academic.section.create', (int) $branch->id))
                ->values();
        }

        $selectedBranchUuids = array_values(array_filter(
            (array) $request->query('branches', $eligibleBranches->pluck('uuid')->all()),
            'is_string',
        ));
        $registeredSteps = $stepRegistry->all();
        $defaultSteps = array_values(array_map(
            static fn ($s): string => $s->key(),
            array_filter($registeredSteps, static fn ($s): bool => $s->isRequired() || $s->isDefaultEnabled()),
        ));
        $selectedStepKeys = array_values(array_filter(
            (array) $request->query('copy_steps', $defaultSteps),
            'is_string',
        ));
        if (! in_array(ClassesAndSectionsCopyStep::KEY, $selectedStepKeys, true)) {
            $selectedStepKeys[] = ClassesAndSectionsCopyStep::KEY;
        }

        $defaultTrack = match ($selectedInstitution?->curriculum) {
            InstitutionCurriculum::Cambridge => AcademicTrack::Cambridge,
            InstitutionCurriculum::Dual => AcademicTrack::Common,
            default => AcademicTrack::National,
        };
        $defaults = $selectedInstitution instanceof Institution
            ? $defaultsResolver->resolveDates($selectedInstitution, $defaultTrack, $defaultsResolver->suggestStartYear($selectedInstitution, $defaultTrack))
            : null;

        $preview = null;
        $stepPreviews = [];
        if ($step === 3 && $source instanceof AcademicSession && $target instanceof AcademicSession) {
            $branchIds = $eligibleBranches
                ->whereIn('uuid', $selectedBranchUuids)
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->values()
                ->all();
            if ($branchIds !== []) {
                $copySubjects = in_array(ClassSubjectsCopyStep::KEY, $selectedStepKeys, true);
                $preview = $previewBuilder->build($source, $target, $branchIds, $copySubjects);
                $stepPreviews = $stepRegistry->previewAll($source, $target, $branchIds, $selectedStepKeys);
            }
        }

        return view('academic::app.sessions.wizard', [
            'step' => $step,
            'institutions' => $institutions,
            'selectedInstitution' => $selectedInstitution,
            'sessions' => $sessions,
            'planningSessions' => $planningSessions,
            'source' => $source,
            'target' => $target,
            'eligibleBranches' => $eligibleBranches,
            'selectedBranchUuids' => $selectedBranchUuids,
            'registeredSteps' => $registeredSteps,
            'selectedStepKeys' => $selectedStepKeys,
            'tracks' => AcademicTrack::cases(),
            'defaultTrack' => $defaultTrack,
            'defaults' => $defaults,
            'preview' => $preview,
            'stepPreviews' => $stepPreviews,
        ]);
    }

    public function stepOne(
        Request $request,
        CreateSession $createSession,
        AcademicCompatibilityValidator $compatibility,
    ): RedirectResponse {
        $this->authorize('create', AcademicSession::class);

        $data = $request->validate([
            'institution_uuid' => ['required', 'string', new TenantExists(Institution::class)],
            'source_session_uuid' => ['required', 'string', new TenantExists(AcademicSession::class)],
            'target_mode' => ['required', 'in:existing,new'],
            'target_session_uuid' => ['nullable', 'string', new TenantExists(AcademicSession::class)],
            'track' => ['nullable', 'string', Rule::enum(AcademicTrack::class)],
            'name' => ['nullable', 'string', 'max:30'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after:starts_on'],
            'admission_opens_on' => ['nullable', 'date'],
            'admission_closes_on' => ['nullable', 'date'],
            'promotion_date' => ['nullable', 'date'],
        ]);

        /** @var Institution $institution */
        $institution = Institution::query()->where('uuid', $data['institution_uuid'])->firstOrFail();
        $this->authorize('create', [AcademicSession::class, $institution]);

        /** @var AcademicSession $source */
        $source = AcademicSession::query()->where('uuid', $data['source_session_uuid'])->firstOrFail();

        if ((int) $source->institution_id !== (int) $institution->id) {
            return back()->withInput()->withErrors(['wizard' => __('academic::errors.cross_institution_mismatch')]);
        }

        try {
            if ($data['target_mode'] === 'new') {
                $target = $createSession->execute(
                    institution: $institution,
                    data: [
                        'track' => AcademicTrack::from((string) ($data['track'] ?: $source->track->value)),
                        'name' => (string) ($data['name'] ?? ''),
                        'starts_on' => (string) ($data['starts_on'] ?? ''),
                        'ends_on' => (string) ($data['ends_on'] ?? ''),
                        'admission_opens_on' => $data['admission_opens_on'] ?? null,
                        'admission_closes_on' => $data['admission_closes_on'] ?? null,
                        'promotion_date' => $data['promotion_date'] ?? null,
                    ],
                    actorUserId: (int) $request->user()?->getAuthIdentifier(),
                    reason: 'Created via new session wizard.',
                );
            } else {
                if (empty($data['target_session_uuid'])) {
                    return back()->withInput()->withErrors(['wizard' => __('academic::errors.wizard_target_not_planning')]);
                }
                /** @var AcademicSession $target */
                $target = AcademicSession::query()->where('uuid', $data['target_session_uuid'])->firstOrFail();
            }
        } catch (DomainRuleViolation $e) {
            return back()->withInput()->withErrors(['wizard' => $e->translatedMessage()]);
        }

        if ((int) $target->institution_id !== (int) $institution->id || $target->status !== SessionStatus::Planning) {
            return back()->withInput()->withErrors(['wizard' => __('academic::errors.wizard_target_not_planning')]);
        }

        if ((int) $target->id === (int) $source->id || ! $compatibility->tracksCompatible($target->track, $source->track)) {
            return back()->withInput()->withErrors(['wizard' => __('academic::errors.wizard_incompatible_sessions')]);
        }

        return redirect()->route('app.academic.sessions.wizard', [
            'step' => 2,
            'institution' => $institution->uuid,
            'source' => $source->uuid,
            'target' => $target->uuid,
        ]);
    }

    public function preview(Request $request): RedirectResponse
    {
        $this->authorize('create', AcademicSession::class);

        $data = $request->validate([
            'institution_uuid' => ['required', 'string', new TenantExists(Institution::class)],
            'source_session_uuid' => ['required', 'string', new TenantExists(AcademicSession::class)],
            'target_session_uuid' => ['required', 'string', new TenantExists(AcademicSession::class)],
            'branches' => ['required', 'array', 'min:1'],
            'branches.*' => ['string', new TenantExists(Branch::class)],
            'copy_steps' => ['nullable', 'array'],
            'copy_steps.*' => ['string'],
        ]);

        return redirect()->route('app.academic.sessions.wizard', [
            'step' => 3,
            'institution' => $data['institution_uuid'],
            'source' => $data['source_session_uuid'],
            'target' => $data['target_session_uuid'],
            'branches' => array_values($data['branches']),
            'copy_steps' => array_values(array_unique(array_merge([ClassesAndSectionsCopyStep::KEY], $data['copy_steps'] ?? []))),
        ]);
    }

    public function run(Request $request, StartSessionCopyWizard $action): RedirectResponse
    {
        $this->authorize('create', AcademicSession::class);

        $data = $request->validate([
            'source_session_uuid' => ['required', 'string', new TenantExists(AcademicSession::class)],
            'target_session_uuid' => ['required', 'string', new TenantExists(AcademicSession::class)],
            'branches' => ['required', 'array', 'min:1'],
            'branches.*' => ['string', new TenantExists(Branch::class)],
            'copy_steps' => ['nullable', 'array'],
            'copy_steps.*' => ['string'],
            'confirm_name' => ['required', 'string'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ]);

        /** @var AcademicSession $source */
        $source = AcademicSession::query()->where('uuid', $data['source_session_uuid'])->firstOrFail();
        /** @var AcademicSession $target */
        $target = AcademicSession::query()->where('uuid', $data['target_session_uuid'])->firstOrFail();

        if (trim($data['confirm_name']) !== $target->name) {
            return back()->withInput()->withErrors(['wizard' => __('academic::errors.session_confirm_name_mismatch')]);
        }

        $branchIds = Branch::query()
            ->whereIn('uuid', $data['branches'])
            ->where('institution_id', $target->institution_id)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all();

        try {
            $operation = $action->execute(
                source: $source,
                target: $target,
                branchIds: $branchIds,
                selectedStepKeys: array_values($data['copy_steps'] ?? []),
                actorUserId: (int) $request->user()?->getAuthIdentifier(),
                reason: $data['reason'],
            );
        } catch (DomainRuleViolation $e) {
            return back()->withInput()->withErrors(['wizard' => $e->translatedMessage()]);
        }

        return redirect()
            ->route('app.core.bulk_operations.show', ['bulkOperation' => $operation->uuid])
            ->with('status', __('academic::screens.wizard.started'));
    }
}
