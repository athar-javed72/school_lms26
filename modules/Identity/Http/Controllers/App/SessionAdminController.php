<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Modules\Identity\Http\Requests\App\DestroyAdminSessionRequest;
use Modules\Identity\Http\Requests\App\IndexSessionAdminRequest;
use Modules\Identity\Queries\SessionAdminListQuery;
use Modules\Identity\Queries\SessionAdminRepository;

final class SessionAdminController extends Controller
{
    public function index(IndexSessionAdminRequest $request, SessionAdminListQuery $query): View
    {
        return view('identity::app.sessions.index', [
            'sessions' => $query->paginate(),
        ]);
    }

    public function destroy(DestroyAdminSessionRequest $request, string $session, SessionAdminRepository $sessions): RedirectResponse
    {
        $sessions->destroyForOrganization($session);

        return back()->with('toast', __('identity::screens.sessions_admin.signed_out'));
    }
}
