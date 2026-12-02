<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\Platform;

use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Modules\Identity\Http\Requests\App\UpdatePasswordRequest;
use Modules\Identity\Models\User;
use Modules\Identity\Queries\SessionAdminRepository;
use Modules\Identity\Services\OrganizationPasswordBroker;

final class PasswordController extends Controller
{
    public function __construct(
        private readonly OrganizationPasswordBroker $broker,
        private readonly SessionAdminRepository $sessions,
    ) {}

    public function edit(): View
    {
        /** @var User $user */
        $user = auth()->user();

        return view('identity::platform.password.edit', [
            'user' => $user,
            'mustChange' => $user->must_change_password,
            'portal' => 'platform',
        ]);
    }

    public function update(UpdatePasswordRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = auth()->user();

        $user->forceFill([
            'password' => (string) $request->validated('password'),
            'must_change_password' => false,
            'password_changed_at' => CarbonImmutable::now(),
        ])->save();

        $this->broker->invalidateForUser($user);

        if ($request->boolean('logout_other_sessions')) {
            $this->sessions->deleteOtherSessionsForUser((int) $user->id, $request->session()->getId());
        }

        return back()->with('toast', __('identity::screens.password.updated'));
    }
}
