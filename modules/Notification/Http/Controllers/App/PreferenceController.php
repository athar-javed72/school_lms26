<?php

declare(strict_types=1);

namespace Modules\Notification\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Identity\Models\User;
use Modules\Notification\Actions\SaveNotificationPreferences;
use Modules\Notification\Http\Requests\SaveNotificationPreferencesRequest;

/**
 * SCR-NTF-002: the signed-in user's opt-outs per event and channel (baseline screen).
 */
final class PreferenceController extends Controller
{
    public function edit(Request $request, SaveNotificationPreferences $preferences): View
    {
        /** @var User $user */
        $user = $request->user();

        return view('notification::app.preferences.edit', [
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
            ->route('app.notification.preferences.edit')
            ->with('toast', __('notification::screens.preferences.saved'));
    }
}
