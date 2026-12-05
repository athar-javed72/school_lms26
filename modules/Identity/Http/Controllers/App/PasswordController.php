<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\App;

use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Modules\Core\Services\ImpersonationGuard;
use Modules\Identity\Http\Requests\App\UpdatePasswordRequest;
use Modules\Identity\Models\User;
use Modules\Identity\Services\ApplyPasswordChangeSideEffects;

final class PasswordController extends Controller
{
    public function __construct(
        private readonly ApplyPasswordChangeSideEffects $passwordChangeSideEffects,
    ) {}

    public function edit(): View
    {
        /** @var User $user */
        $user = auth()->user();

        return view('identity::app.password.edit', [
            'user' => $user,
            'mustChange' => $user->must_change_password,
            'portal' => 'app',
        ]);
    }

    public function update(UpdatePasswordRequest $request, ImpersonationGuard $impersonation): RedirectResponse
    {
        $impersonation->assertCanChangeSecurity();

        /** @var User $user */
        $user = auth()->user();

        $user->forceFill([
            'password' => (string) $request->validated('password'),
            'must_change_password' => false,
            'password_changed_at' => CarbonImmutable::now(),
        ])->save();

        $this->passwordChangeSideEffects->handle(
            user: $user,
            keepSessionId: $request->session()->getId(),
            portal: 'app',
        );

        $user->refresh();

        if (! $user->hasEnabledTwoFactorAuthentication()) {
            return redirect()
                ->route('app.identity.two_factor.edit')
                ->with('toast', __('identity::screens.password.updated'));
        }

        return back()->with('toast', __('identity::screens.password.updated'));
    }
}
