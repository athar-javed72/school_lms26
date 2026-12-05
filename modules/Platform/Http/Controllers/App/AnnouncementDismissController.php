<?php

declare(strict_types=1);

namespace Modules\Platform\Http\Controllers\App;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Identity\Contracts\UserPreferenceStore;
use Modules\Identity\Models\User;
use Modules\Platform\Models\PlatformAnnouncement;

final class AnnouncementDismissController extends Controller
{
    use AuthorizesRequests;

    public function dismiss(Request $request, string $announcement, UserPreferenceStore $preferences): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $this->authorize('viewSelf', $user);

        $record = PlatformAnnouncement::query()->where('uuid', $announcement)->firstOrFail();
        $dismissed = $preferences->get($user, 'dismissed_announcements', []);
        if (! is_array($dismissed)) {
            $dismissed = [];
        }
        $dismissed[] = $record->uuid;
        $preferences->put($user, 'dismissed_announcements', array_values(array_unique($dismissed)));

        return back();
    }
}
