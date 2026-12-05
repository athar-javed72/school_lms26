<?php

declare(strict_types=1);

namespace Modules\Audit\Http\Controllers\Platform;

use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Modules\Audit\Models\AuditLog;

final class AuditLogController extends Controller
{
    public function index(): View
    {
        Gate::authorize('platform.audit.view');

        $logs = AuditLog::query()
            ->where(static function ($query): void {
                $query->where('module', 'platform')
                    ->orWhereNotNull('impersonator_user_id');
            })
            ->orderByDesc('created_at')
            ->paginate(25);

        return view('audit::platform.logs.index', ['logs' => $logs]);
    }
}
