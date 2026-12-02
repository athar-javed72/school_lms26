<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\Auth;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Modules\Identity\Http\Requests\Auth\TwoFactorChallengeRequest;
use Modules\Identity\Models\User;
use Modules\Identity\Services\HomeRedirector;
use Modules\Identity\Support\AuthRoutes;

final class TwoFactorChallengeController extends Controller
{
    public function __construct(
        private readonly TwoFactorAuthenticationProvider $provider,
        private readonly HomeRedirector $homeRedirector,
    ) {}

    public function show(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        if (! $user instanceof User || ! $user->hasEnabledTwoFactorAuthentication()) {
            return redirect()->route(AuthRoutes::loginRouteName($request));
        }

        return view('identity::public.two-factor-challenge');
    }

    public function verify(TwoFactorChallengeRequest $request): RedirectResponse
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return redirect()->route(AuthRoutes::loginRouteName($request));
        }

        $valid = false;

        if ($request->filled('recovery_code')) {
            $valid = $this->validRecoveryCode($user, (string) $request->input('recovery_code'));
        } elseif ($request->filled('code') && is_string($user->two_factor_secret)) {
            $valid = $this->provider->verify(
                decrypt($user->two_factor_secret),
                (string) $request->input('code'),
            );
        }

        if (! $valid) {
            return back()->withErrors(['code' => __('identity::auth.two_factor.invalid')]);
        }

        $request->session()->put('auth.two_factor_confirmed', true);
        $request->session()->regenerate();

        return redirect()->intended($this->homeRedirector->url($user));
    }

    private function validRecoveryCode(User $user, string $code): bool
    {
        $codes = $user->recoveryCodes();
        $normalized = strtoupper(str_replace(' ', '', trim($code)));

        if (! in_array($normalized, $codes, true)) {
            return false;
        }

        $remaining = array_values(array_filter(
            $codes,
            static fn (string $item): bool => $item !== $normalized,
        ));

        $user->forceFill([
            'two_factor_recovery_codes' => encrypt(json_encode($remaining, JSON_THROW_ON_ERROR)),
        ])->save();

        return true;
    }
}
