<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\Auth;

use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Enums\OtpPurpose;
use Modules\Identity\Http\Requests\Auth\OtpRequestRequest;
use Modules\Identity\Http\Requests\Auth\OtpVerifyRequest;
use Modules\Identity\Services\ApplyPasswordChangeSideEffects;
use Modules\Identity\Services\CompleteAuthenticatedSession;
use Modules\Identity\Services\DeviceTokenCookie;
use Modules\Identity\Services\HomeRedirector;
use Modules\Identity\Services\OtpService;
use Modules\Identity\Services\UserLookupByDestination;
use Modules\Identity\Support\AuthRoutes;
use Symfony\Component\HttpFoundation\Response;

final class OtpController extends Controller
{
    public function __construct(
        private readonly OtpService $otpService,
        private readonly UserLookupByDestination $userLookup,
        private readonly CompleteAuthenticatedSession $completeSession,
        private readonly DeviceTokenCookie $deviceTokenCookie,
        private readonly HomeRedirector $homeRedirector,
        private readonly ApplyPasswordChangeSideEffects $passwordChangeSideEffects,
    ) {}

    public function showRequest(): View
    {
        return view('identity::public.otp-request');
    }

    public function submitRequest(OtpRequestRequest $request): RedirectResponse
    {
        $destination = (string) $request->validated('destination');
        $platformHost = $this->isPlatformHost($request);
        $user = $this->userLookup->find($destination, $platformHost);

        if ($user !== null) {
            try {
                $this->otpService->issue($destination, OtpPurpose::Activation, $user);
            } catch (DomainRuleViolation) {
                // Uniform success response.
            }
        }

        $request->session()->put('otp.destination', $destination);

        return redirect()
            ->route('auth.otp.verify.show')
            ->with('status', __('identity::auth.otp.sent'));
    }

    public function showVerify(Request $request): View
    {
        return view('identity::public.otp-verify', [
            'destination' => $request->session()->get('otp.destination', old('destination')),
        ]);
    }

    public function submitVerify(OtpVerifyRequest $request): RedirectResponse|Response
    {
        $destination = (string) $request->validated('destination');
        $code = (string) $request->validated('code');
        $platformHost = $this->isPlatformHost($request);
        $user = $this->userLookup->find($destination, $platformHost);

        if ($user === null || ! $this->otpService->verify($destination, OtpPurpose::Activation, $code)) {
            return back()
                ->withInput($request->except('password', 'password_confirmation'))
                ->withErrors(['code' => __('identity::auth.otp.invalid')]);
        }

        $verifiedAt = CarbonImmutable::now();
        $updates = [
            'password' => (string) $request->validated('password'),
            'must_change_password' => false,
            'password_changed_at' => $verifiedAt,
        ];

        if (str_contains($destination, '@')) {
            $updates['email_verified_at'] = $verifiedAt;
        } else {
            $updates['mobile_verified_at'] = $verifiedAt;
        }

        $user->forceFill($updates)->save();

        $portal = $platformHost ? 'platform' : 'app';

        if ($request->boolean('login_after')) {
            $deviceToken = $this->completeSession->complete($request, $user);
            $this->passwordChangeSideEffects->handle(
                user: $user,
                keepSessionId: $request->session()->getId(),
                portal: $portal,
            );
            $redirect = redirect()->intended($this->homeRedirector->url($user));

            return $redirect->withCookie($this->deviceTokenCookie->makeCookie($deviceToken));
        }

        $this->passwordChangeSideEffects->handle(
            user: $user,
            keepSessionId: null,
            portal: $portal,
        );

        return redirect()
            ->route(AuthRoutes::loginRouteName($request))
            ->with('status', __('identity::auth.otp.activated'));
    }

    private function isPlatformHost(Request $request): bool
    {
        $platformHost = strtolower((string) config('darsora.hosts.platform'));

        return strtolower($request->getHost()) === $platformHost;
    }
}
