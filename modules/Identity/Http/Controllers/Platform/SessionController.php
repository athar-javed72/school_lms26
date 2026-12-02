<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\Platform;

use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Modules\Identity\Actions\RevokeTrustedDevice;
use Modules\Identity\Http\Requests\App\DestroyOwnSessionRequest;
use Modules\Identity\Http\Requests\App\DestroyTrustedDeviceRequest;
use Modules\Identity\Models\TrustedDevice;
use Modules\Identity\Models\User;
use Modules\Identity\Queries\SessionAdminRepository;
use Modules\Identity\Queries\UserSessionListQuery;

final class SessionController extends Controller
{
    public function __construct(
        private readonly UserSessionListQuery $sessions,
        private readonly SessionAdminRepository $sessionRepository,
        private readonly RevokeTrustedDevice $revokeTrustedDevice,
    ) {}

    public function index(): View
    {
        /** @var User $user */
        $user = auth()->user();

        $devices = TrustedDevice::query()
            ->where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->orderByDesc('last_used_at')
            ->get();

        return view('identity::platform.sessions.index', [
            'sessions' => $this->sessions->forUser((int) $user->id, session()->getId()),
            'devices' => $devices,
            'selfService' => true,
            'portal' => 'platform',
        ]);
    }

    public function destroy(DestroyOwnSessionRequest $request, string $session): RedirectResponse
    {
        /** @var User $user */
        $user = auth()->user();

        if ($session === $request->session()->getId()) {
            return back()->withErrors(['session' => __('identity::screens.sessions.cannot_revoke_current')]);
        }

        $this->sessionRepository->deleteSessionForUser($session, (int) $user->id);

        return back()->with('toast', __('identity::screens.sessions.revoked'));
    }

    public function destroyTrustedDevice(DestroyTrustedDeviceRequest $request, TrustedDevice $trustedDevice): RedirectResponse
    {
        /** @var User $user */
        $user = auth()->user();

        if ((int) $trustedDevice->user_id !== (int) $user->id) {
            abort(404);
        }

        $this->revokeTrustedDevice->execute($trustedDevice, (int) $user->id);

        return back()->with('toast', __('identity::screens.sessions.device_revoked'));
    }
}
