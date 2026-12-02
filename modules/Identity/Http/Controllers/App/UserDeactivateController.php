<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Modules\Identity\Actions\DeactivateUser;
use Modules\Identity\Http\Requests\App\DeactivateUserRequest;
use Modules\Identity\Models\User;

final class UserDeactivateController extends Controller
{
    public function __invoke(DeactivateUserRequest $request, User $user, DeactivateUser $action): RedirectResponse
    {
        $action->execute($user, (string) $request->validated('reason'));

        return redirect()
            ->route('app.identity.users.index')
            ->with('toast', __('identity::screens.users.deactivated'));
    }
}
