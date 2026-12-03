<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Http\Requests\App\DestroyAdminSessionRequest;
use Modules\Identity\Http\Requests\App\IndexSessionAdminRequest;
use Modules\Identity\Queries\SessionAdminListQuery;
use Modules\Identity\Queries\SessionAdminRepository;

final class SessionAdminController extends Controller
{
    public function index(IndexSessionAdminRequest $request, SessionAdminListQuery $query): View
    {
        return view('identity::app.sessions-admin.index', [
            'sessions' => $query->paginate(),
        ]);
    }

    public function destroy(
        DestroyAdminSessionRequest $request,
        string $session,
        SessionAdminRepository $sessions,
        AuditRecorder $auditRecorder,
    ): RedirectResponse {
        if (! $sessions->destroyForOrganization($session)) {
            abort(404);
        }

        $auditRecorder->record(new AuditEntry(
            action: 'identity.session.revoked',
            module: 'identity',
            auditableType: 'session',
            auditableId: null,
            auditableUuid: null,
            oldValues: null,
            newValues: [
                'session_id' => $session,
            ],
            reason: 'Administrative force sign-out',
            metadata: [
                'organization_id' => Tenancy::current()->requireOrganization(),
            ],
        ));

        return back()->with('toast', __('identity::screens.sessions_admin.signed_out'));
    }
}
