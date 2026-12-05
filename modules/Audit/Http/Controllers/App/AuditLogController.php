<?php

declare(strict_types=1);

namespace Modules\Audit\Http\Controllers\App;

use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Audit\Models\AuditLog;
use Modules\Core\Tenancy\Tenancy;

final class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', AuditLog::class);

        $organizationId = Tenancy::current()->requireOrganization();
        $query = AuditLog::query()->where('organization_id', $organizationId)->orderByDesc('created_at');

        if ($request->filled('user')) {
            $query->where('user_id', (int) $request->query('user'));
        }
        if ($request->filled('module')) {
            $query->where('module', (string) $request->query('module'));
        }
        if ($request->filled('action')) {
            $query->where('action', (string) $request->query('action'));
        }
        if ($request->filled('record')) {
            $query->where('auditable_uuid', (string) $request->query('record'));
        }
        if ($request->filled('ip')) {
            $query->where('ip_address', (string) $request->query('ip'));
        }
        if ($request->filled('from')) {
            $query->whereDate('created_at', '>=', (string) $request->query('from'));
        }
        if ($request->filled('to')) {
            $query->whereDate('created_at', '<=', (string) $request->query('to'));
        }

        return view('audit::app.logs.index', [
            'logs' => $query->paginate(25)->withQueryString(),
            'filters' => $request->only(['user', 'module', 'action', 'record', 'ip', 'from', 'to']),
        ]);
    }

    public function show(string $log): View
    {
        $organizationId = Tenancy::current()->requireOrganization();
        $entry = AuditLog::query()
            ->where('organization_id', $organizationId)
            ->where('uuid', $log)
            ->firstOrFail();

        $this->authorize('view', $entry);

        return view('audit::app.logs.show', ['entry' => $entry]);
    }
}
