<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\Auth;

use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Enums\OtpChannel;
use Modules\Identity\Http\Requests\Auth\PasswordResetRequestRequest;
use Modules\Identity\Http\Requests\Auth\PasswordResetSubmitRequest;
use Modules\Identity\Notifications\PasswordResetMail;
use Modules\Identity\Services\ApplyPasswordChangeSideEffects;
use Modules\Identity\Services\OrganizationPasswordBroker;
use Modules\Identity\Services\UserLookupByDestination;
use Modules\Identity\Support\AuthRoutes;

final class PasswordResetController extends Controller
{
    public function __construct(
        private readonly OrganizationPasswordBroker $broker,
        private readonly UserLookupByDestination $userLookup,
        private readonly ApplyPasswordChangeSideEffects $passwordChangeSideEffects,
    ) {}

    public function showRequest(): View
    {
        return view('identity::public.password-request');
    }

    public function submitRequest(PasswordResetRequestRequest $request): RedirectResponse
    {
        $identifier = (string) $request->validated('identifier');
        $platformHost = $this->isPlatformHost($request);
        $user = $this->userLookup->find($identifier, $platformHost);

        if ($user !== null && is_string($user->email) && $user->email !== '') {
            $token = $this->broker->createToken($user, OtpChannel::Email);
            $url = route('auth.password.reset.show', ['token' => $token]);

            Mail::to($user->email)->send(new PasswordResetMail($user, $url));
        }

        return back()->with('status', __('identity::auth.password_reset.sent'));
    }

    public function showReset(Request $request, ?string $token = null): View|RedirectResponse
    {
        $token = $token ?? $request->query('token');
        if (! is_string($token) || $token === '') {
            return redirect()->route('auth.password.request.show');
        }

        $user = $this->broker->validate($token, $this->organizationIdForBroker($request));
        if ($user === null) {
            return redirect()
                ->route('auth.password.request.show')
                ->withErrors(['identifier' => __('identity::auth.password_reset.invalid')]);
        }

        return view('identity::public.password-reset', [
            'token' => $token,
        ]);
    }

    public function submitReset(PasswordResetSubmitRequest $request): RedirectResponse
    {
        $token = (string) $request->validated('token');
        $user = $this->broker->validate($token, $this->organizationIdForBroker($request));

        if ($user === null) {
            return back()->withErrors(['password' => __('identity::auth.password_reset.invalid')]);
        }

        $user->forceFill([
            'password' => (string) $request->validated('password'),
            'must_change_password' => false,
            'password_changed_at' => CarbonImmutable::now(),
        ])->save();

        $this->broker->markUsed($token);
        $this->passwordChangeSideEffects->handle(
            user: $user,
            keepSessionId: null,
            portal: $this->isPlatformHost($request) ? 'platform' : 'app',
        );

        return redirect()
            ->route(AuthRoutes::loginRouteName($request))
            ->with('status', __('identity::auth.password_reset.done'));
    }

    private function isPlatformHost(Request $request): bool
    {
        $platformHost = strtolower((string) config('darsora.hosts.platform'));

        return strtolower($request->getHost()) === $platformHost;
    }

    private function organizationIdForBroker(Request $request): ?int
    {
        if ($this->isPlatformHost($request)) {
            return null;
        }

        if (! Tenancy::current()->hasOrganization()) {
            return null;
        }

        return Tenancy::current()->requireOrganization();
    }
}
