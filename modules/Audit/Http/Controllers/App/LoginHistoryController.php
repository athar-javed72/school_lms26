<?php

declare(strict_types=1);

namespace Modules\Audit\Http\Controllers\App;

use Illuminate\View\View;
use Modules\Audit\Models\LoginEvent;
use Modules\Core\Tenancy\Tenancy;

final class LoginHistoryController extends Controller
{
    public function index(): View
    {
        $this->authorize('viewAny', LoginEvent::class);

        $organizationId = Tenancy::current()->requireOrganization();
        $events = LoginEvent::query()
            ->where('organization_id', $organizationId)
            ->orderByDesc('created_at')
            ->paginate(25);

        return view('audit::app.login-history.index', ['events' => $events]);
    }
}
