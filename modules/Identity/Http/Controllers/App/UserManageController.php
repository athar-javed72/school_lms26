<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Modules\Identity\Actions\ForcePasswordChange;
use Modules\Identity\Actions\ResetTwoFactor;
use Modules\Identity\Actions\UnlockUser;
use Modules\Identity\Http\Requests\App\UserManageRequest;
use Modules\Identity\Models\User;

final class UserManageController extends Controller
{
    public function __invoke(
        UserManageRequest $request,
        User $user,
        UnlockUser $unlockUser,
        ForcePasswordChange $forcePasswordChange,
        ResetTwoFactor $resetTwoFactor,
    ): RedirectResponse {
        $action = $request->validated('action');
        $reason = $request->validated('reason');

        match ($action) {
            'unlock' => $unlockUser->execute($user, $reason ?? 'Administrative unlock'),
            'force_password' => $forcePasswordChange->execute($user),
            'reset_two_factor' => $resetTwoFactor->execute($user, (string) $reason),
            default => abort(422),
        };

        return back()->with('toast', __('identity::screens.users.manage_success'));
    }
}
