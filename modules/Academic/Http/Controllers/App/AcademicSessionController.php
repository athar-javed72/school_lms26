<?php

declare(strict_types=1);

namespace Modules\Academic\Http\Controllers\App;

use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Academic\Actions\ActivateSession;
use Modules\Academic\Actions\CloseSession;
use Modules\Academic\Actions\CreateSession;
use Modules\Academic\Actions\DeleteSession;
use Modules\Academic\Actions\StartClosingSession;
use Modules\Academic\Actions\UpdateSession;
use Modules\Academic\Contracts\SessionCloseCheckRegistry;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Enums\SessionStatus;
use Modules\Academic\Http\Requests\App\ActivateSessionRequest;
use Modules\Academic\Http\Requests\App\CloseSessionRequest;
use Modules\Academic\Http\Requests\App\StoreSessionRequest;
use Modules\Academic\Http\Requests\App\UpdateSessionRequest;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Services\SessionDefaultsResolver;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Organization\Enums\InstitutionCurriculum;
use Modules\Organization\Models\Institution;

final class AcademicSessionController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', AcademicSession::class);

        $user = $request->user();
        $institutions = $this->allowedInstitutions($user, 'academic.session.view');
        $institutionUuid = is_string($request->query('institution')) ? $request->query('institution') : null;
        $trackFilter = AcademicTrack::tryFrom((string) $request->query('track', ''));
        $statusFilter = SessionStatus::tryFrom((string) $request->query('status', ''));

        $query = AcademicSession::query()
            ->visibleTo($user, 'academic.session.view')
            ->with('institution')
            ->orderByDesc('starts_on')
            ->orderBy('track');

        $selectedInstitution = null;
        if ($institutionUuid !== null && $institutionUuid !== '') {
            $selectedInstitution = $institutions->firstWhere('uuid', $institutionUuid);
            if ($selectedInstitution instanceof Institution) {
                $query->where('institution_id', $selectedInstitution->id);
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        if ($trackFilter instanceof AcademicTrack) {
            $query->where('track', $trackFilter->value);
        }

        if ($statusFilter instanceof SessionStatus) {
            $query->where('status', $statusFilter->value);
        }

        $sessions = $query->paginate(25)->withQueryString();

        return view('academic::app.sessions.index', [
            'sessions' => $sessions,
            'institutions' => $institutions,
            'selectedInstitution' => $selectedInstitution,
            'trackFilter' => $trackFilter,
            'statusFilter' => $statusFilter,
            'tracks' => AcademicTrack::cases(),
            'statuses' => SessionStatus::cases(),
        ]);
    }

    public function create(Request $request, SessionDefaultsResolver $defaultsResolver): View
    {
        $this->authorize('create', AcademicSession::class);

        $institutions = $this->allowedInstitutions($request->user(), 'academic.session.create');
        $requestedUuid = is_string($request->query('institution')) && $request->query('institution') !== ''
            ? $request->query('institution')
            : null;

        if ($requestedUuid !== null) {
            $requested = Institution::query()->where('uuid', $requestedUuid)->first();
            if ($requested instanceof Institution) {
                $this->authorize('create', [AcademicSession::class, $requested]);
            }
        }

        $selectedInstitution = $this->resolveSelectedInstitution($requestedUuid, $institutions);
        $trackParam = AcademicTrack::tryFrom((string) $request->query('track', ''));
        $track = $trackParam ?? match ($selectedInstitution?->curriculum) {
            InstitutionCurriculum::Cambridge => AcademicTrack::Cambridge,
            InstitutionCurriculum::Dual => AcademicTrack::Common,
            default => AcademicTrack::National,
        };

        $startYear = $selectedInstitution instanceof Institution
            ? $defaultsResolver->suggestStartYear($selectedInstitution, $track)
            : CarbonImmutable::now('UTC')->year;
        $defaults = $selectedInstitution instanceof Institution
            ? $defaultsResolver->resolveDates($selectedInstitution, $track, $startYear)
            : null;

        return view('academic::app.sessions.form', [
            'session' => null,
            'institutions' => $institutions,
            'selectedInstitution' => $selectedInstitution,
            'defaultTrack' => $track,
            'defaults' => $defaults,
            'tracks' => AcademicTrack::cases(),
        ]);
    }

    public function store(StoreSessionRequest $request, CreateSession $action): RedirectResponse
    {
        /** @var Institution $institution */
        $institution = Institution::query()
            ->where('uuid', (string) $request->validated('institution_uuid'))
            ->firstOrFail();

        try {
            $session = $action->execute(
                institution: $institution,
                data: [
                    'track' => AcademicTrack::from((string) $request->validated('track')),
                    'name' => (string) $request->validated('name'),
                    'starts_on' => (string) $request->validated('starts_on'),
                    'ends_on' => (string) $request->validated('ends_on'),
                    'admission_opens_on' => $request->validated('admission_opens_on'),
                    'admission_closes_on' => $request->validated('admission_closes_on'),
                    'promotion_date' => $request->validated('promotion_date'),
                ],
                actorUserId: (int) $request->user()?->getAuthIdentifier(),
                reason: $request->validated('reason'),
            );
        } catch (DomainRuleViolation $e) {
            return back()->withInput()->withErrors(['session' => $e->translatedMessage()]);
        }

        return redirect()
            ->route('app.academic.sessions.index', ['institution' => $institution->uuid])
            ->with('status', __('academic::screens.sessions.created', ['name' => $session->name]));
    }

    public function edit(AcademicSession $session): View
    {
        $this->authorize('update', $session);
        $session->load('institution');

        return view('academic::app.sessions.form', [
            'session' => $session,
            'institutions' => collect([$session->institution])->filter(),
            'selectedInstitution' => $session->institution,
            'defaultTrack' => $session->track,
            'defaults' => null,
            'tracks' => AcademicTrack::cases(),
        ]);
    }

    public function update(UpdateSessionRequest $request, AcademicSession $session, UpdateSession $action): RedirectResponse
    {
        try {
            $payload = [];
            foreach (['name', 'starts_on', 'ends_on', 'admission_opens_on', 'admission_closes_on', 'promotion_date'] as $field) {
                if ($request->exists($field) && $request->input($field) !== null) {
                    $payload[$field] = (string) $request->input($field);
                } elseif ($request->exists($field) && in_array($field, ['admission_opens_on', 'admission_closes_on', 'promotion_date'], true)) {
                    $payload[$field] = null;
                }
            }

            $action->execute(
                session: $session,
                data: $payload,
                actorUserId: (int) $request->user()?->getAuthIdentifier(),
                reason: $request->validated('reason'),
            );
        } catch (DomainRuleViolation $e) {
            return back()->withInput()->withErrors(['session' => $e->translatedMessage()]);
        }

        return redirect()
            ->route('app.academic.sessions.edit', $session)
            ->with('status', __('academic::screens.sessions.updated'));
    }

    public function destroy(Request $request, AcademicSession $session, DeleteSession $action): RedirectResponse
    {
        $this->authorize('delete', $session);

        try {
            $action->execute(
                session: $session,
                actorUserId: (int) $request->user()?->getAuthIdentifier(),
                reason: is_string($request->input('reason')) ? $request->input('reason') : null,
            );
        } catch (DomainRuleViolation $e) {
            return back()->withErrors(['session' => $e->translatedMessage()]);
        }

        return redirect()
            ->route('app.academic.sessions.index')
            ->with('status', __('academic::screens.sessions.deleted'));
    }

    public function showActivate(AcademicSession $session, ActivateSession $action): View
    {
        $this->authorize('manage', $session);
        $session->load('institution');

        $checks = $action->evaluatePreconditions($session);
        $allPassed = collect($checks)->every(static fn (array $check): bool => $check['passed']);
        $canOverrideStartDate = collect($checks)
            ->reject(static fn (array $check): bool => $check['key'] === 'start_date_reached')
            ->every(static fn (array $check): bool => $check['passed']);

        return view('academic::app.sessions.activate', [
            'session' => $session,
            'checks' => $checks,
            'allPassed' => $allPassed,
            'canOverrideStartDate' => $canOverrideStartDate,
        ]);
    }

    public function activate(ActivateSessionRequest $request, AcademicSession $session, ActivateSession $action): RedirectResponse
    {
        try {
            $action->execute(
                session: $session,
                actorUserId: (int) $request->user()?->getAuthIdentifier(),
                overrideStartDate: $request->boolean('override_start_date'),
                reason: $request->validated('reason'),
            );
        } catch (DomainRuleViolation $e) {
            return back()->withInput()->withErrors(['activate' => $e->translatedMessage()]);
        }

        return redirect()
            ->route('app.academic.sessions.index')
            ->with('status', __('academic::screens.sessions.activated', ['name' => $session->name]));
    }

    public function startClosing(Request $request, AcademicSession $session, StartClosingSession $action): RedirectResponse
    {
        $this->authorize('manage', $session);

        try {
            $action->execute(
                session: $session,
                actorUserId: (int) $request->user()?->getAuthIdentifier(),
                reason: is_string($request->input('reason')) ? $request->input('reason') : null,
            );
        } catch (DomainRuleViolation $e) {
            return back()->withErrors(['session' => $e->translatedMessage()]);
        }

        return redirect()
            ->route('app.academic.sessions.index')
            ->with('status', __('academic::screens.sessions.closing_started', ['name' => $session->name]));
    }

    public function showClose(AcademicSession $session, SessionCloseCheckRegistry $closeChecks): View
    {
        $this->authorize('manage', $session);
        $session->load('institution');

        $results = $closeChecks->run($session);
        $registeredCount = count($closeChecks->all());
        $allPassed = collect($results)->every(static fn ($result): bool => $result->passed);
        $isClosing = $session->status === SessionStatus::Closing;

        return view('academic::app.sessions.close', [
            'session' => $session,
            'results' => $results,
            'registeredCount' => $registeredCount,
            'allPassed' => $allPassed,
            'isClosing' => $isClosing,
            'canClose' => $isClosing && $allPassed,
        ]);
    }

    public function close(CloseSessionRequest $request, AcademicSession $session, CloseSession $action): RedirectResponse
    {
        try {
            $action->execute(
                session: $session,
                actorUserId: (int) $request->user()?->getAuthIdentifier(),
                reason: (string) $request->validated('reason'),
            );
        } catch (DomainRuleViolation $e) {
            return back()->withErrors(['session' => $e->translatedMessage()]);
        }

        return redirect()
            ->route('app.academic.sessions.index')
            ->with('status', __('academic::screens.sessions.closed', ['name' => $session->name]));
    }
}
