<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Modules\Core\Services\ImpersonationGuard;
use Modules\Identity\Http\Requests\App\ConfirmTwoFactorRequest;
use Modules\Identity\Http\Requests\App\EnableTwoFactorSetupRequest;
use Modules\Identity\Http\Requests\App\RegenerateRecoveryCodesRequest;
use Modules\Identity\Models\User;

final class TwoFactorSetupController extends Controller
{
    public function __construct(
        private readonly EnableTwoFactorAuthentication $enable,
        private readonly ConfirmTwoFactorAuthentication $confirm,
        private readonly GenerateNewRecoveryCodes $generateRecoveryCodes,
    ) {}

    public function edit(Request $request): View
    {
        /** @var User $user */
        $user = auth()->user();

        $step = (int) $request->query('step', $this->defaultStep($user));
        $step = max(1, min(3, $step));

        if ($step === 1 && ! $user->two_factor_secret) {
            ($this->enable)($user);
            $user = $user->fresh() ?? $user;
        }

        $qr = null;
        $secret = null;
        if ($user->two_factor_secret) {
            $secret = decrypt($user->two_factor_secret);
            $qr = $user->twoFactorQrCodeSvg();
        }

        $recoveryCodes = $user->two_factor_confirmed_at ? $user->recoveryCodes() : [];

        return view('identity::app.two-factor.edit', [
            'user' => $user,
            'step' => $step,
            'qr' => $qr,
            'secret' => $secret,
            'recoveryCodes' => $recoveryCodes,
            'portal' => 'app',
        ]);
    }

    public function enable(EnableTwoFactorSetupRequest $request, ImpersonationGuard $impersonation): RedirectResponse
    {
        $impersonation->assertCanChangeSecurity();

        /** @var User $user */
        $user = auth()->user();
        ($this->enable)($user);

        return redirect()->route('app.identity.two_factor.edit', ['step' => 2]);
    }

    public function confirm(ConfirmTwoFactorRequest $request, ImpersonationGuard $impersonation): RedirectResponse
    {
        $impersonation->assertCanChangeSecurity();

        /** @var User $user */
        $user = auth()->user();

        ($this->confirm)($user, (string) $request->validated('code'));

        $request->session()->put('auth.two_factor_confirmed', true);

        return redirect()->route('app.identity.two_factor.edit', ['step' => 3]);
    }

    public function downloadRecovery(RegenerateRecoveryCodesRequest $request, ImpersonationGuard $impersonation): RedirectResponse
    {
        $impersonation->assertCanChangeSecurity();

        /** @var User $user */
        $user = auth()->user();

        if (! $user->two_factor_confirmed_at) {
            return redirect()->route('app.identity.two_factor.edit');
        }

        ($this->generateRecoveryCodes)($user);

        return redirect()->route('app.identity.two_factor.edit', ['step' => 3])
            ->with('toast', __('identity::screens.two_factor.recovery_regenerated'));
    }

    private function defaultStep(User $user): int
    {
        if (! $user->two_factor_secret) {
            return 1;
        }

        if ($user->two_factor_confirmed_at === null) {
            return 2;
        }

        return 3;
    }
}
