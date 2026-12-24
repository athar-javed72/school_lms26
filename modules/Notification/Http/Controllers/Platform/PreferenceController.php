<?php

declare(strict_types=1);

namespace Modules\Notification\Http\Controllers\Platform;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Identity\Models\User;
use Modules\Notification\Actions\SaveNotificationPreferences;
use Modules\Notification\Http\Requests\SaveNotificationPreferencesRequest;

/**
 * SCR-NTF-002 on the platform portal. Platform accounts have no organization, so the matrix is
 * kept in the user's preferences bag.
 */
final class PreferenceController extends Controller
{
    public function edit(Request $request, SaveNotificationPreferences $preferences): View
    {
        /** @var User $user */
        $user = $request->user();

        return view('notification::platform.preferences.edit', [
            'groups' => $preferences->grouped(),
            'hasMutable' => $preferences->mutable() !== [],
            'optOuts' => $preferences->optOuts($user),
        ]);
    }

    public function update(SaveNotificationPreferencesRequest $request, SaveNotificationPreferences $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $action->execute($user, $request->matrix());

        return redirect()
            ->route('platform.notification.preferences.edit')
            ->with('toast', __('notification::screens.preferences.saved'));
    }
}
