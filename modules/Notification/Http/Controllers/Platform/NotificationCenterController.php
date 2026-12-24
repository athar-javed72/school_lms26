<?php

declare(strict_types=1);

namespace Modules\Notification\Http\Controllers\Platform;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Identity\Models\User;
use Modules\Notification\Actions\MarkNotificationsRead;
use Modules\Notification\Queries\NotificationCentreQuery;
use Modules\Notification\Support\SafeRedirect;

/**
 * SCR-NTF-001 on the platform portal: the platform user's own in-app notifications.
 */
final class NotificationCenterController extends Controller
{
    public function index(Request $request, NotificationCentreQuery $centre): View
    {
        /** @var User $user */
        $user = $request->user();
        $unreadOnly = $request->query('filter') === 'unread';

        return view('notification::platform.notifications.index', [
            'notifications' => $centre->paginate($user, $unreadOnly),
            'unreadCount' => $centre->unreadCount($user),
            'unreadOnly' => $unreadOnly,
        ]);
    }

    public function markRead(Request $request, string $notification, MarkNotificationsRead $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $action->execute($user, $notification);

        $target = SafeRedirect::target($request);

        return $target !== null
            ? redirect()->to($target)
            : redirect()->route('platform.notification.notifications.index');
    }

    public function markAllRead(Request $request, MarkNotificationsRead $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $count = $action->execute($user);

        return redirect()
            ->route('platform.notification.notifications.index')
            ->with('toast', trans_choice('notification::screens.centre.marked_all', $count, ['count' => $count]));
    }
}
