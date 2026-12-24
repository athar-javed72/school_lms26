<?php

declare(strict_types=1);

namespace Modules\Audit\Http\Controllers\App;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Audit\Models\AuditLog;
use Modules\Audit\Queries\AuditLogQuery;
use Modules\Core\Contracts\ImportExport\ExportJobStarter;
use Modules\Core\Tenancy\Tenancy;

final class AuditLogController extends Controller
{
    public function index(Request $request, AuditLogQuery $queryBuilder): View
    {
        $this->authorize('viewAny', AuditLog::class);

        $organizationId = Tenancy::current()->requireOrganization();
        $filters = $request->only(['user', 'module', 'action', 'record', 'ip', 'from', 'to']);
        $query = $queryBuilder->build($organizationId, $filters);

        return view('audit::app.logs.index', [
            'logs' => $query->paginate(25)->withQueryString(),
            'filters' => $filters,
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

    public function exportModal(Request $request): View
    {
        $this->authorize('export', AuditLog::class);

        $filters = $request->only(['user', 'module', 'action', 'record', 'ip', 'from', 'to']);

        return view('audit::app.logs.export', [
            'filters' => $filters,
        ]);
    }

    public function export(Request $request, ExportJobStarter $exports): RedirectResponse|JsonResponse
    {
        $this->authorize('export', AuditLog::class);

        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'format' => ['sometimes', 'in:xlsx,csv'],
            'user' => ['nullable', 'string', 'max:40'],
            'module' => ['nullable', 'string', 'max:40'],
            'action' => ['nullable', 'string', 'max:100'],
            'record' => ['nullable', 'string', 'max:26'],
            'ip' => ['nullable', 'string', 'max:45'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $user = $request->user();
        abort_if($user === null, 403);

        $format = isset($validated['format']) && is_string($validated['format']) ? $validated['format'] : 'xlsx';
        $filters = array_filter(
            $request->only(['user', 'module', 'action', 'record', 'ip', 'from', 'to']),
            static fn (mixed $v): bool => is_scalar($v) && trim((string) $v) !== '',
        );

        $ref = $exports->queue(
            actor: $user,
            exportType: 'audit_log',
            format: $format,
            filters: $filters,
            locale: app()->getLocale(),
        );

        if ($request->expectsJson()) {
            return response()->json([
                'uuid' => $ref->uuid,
                'export_type' => $ref->exportType,
                'format' => $ref->format,
                'status' => $ref->status,
                'exports_url' => route('app.import_export.export_jobs.index'),
            ], 202);
        }

        return redirect()
            ->route('app.import_export.export_jobs.index')
            ->with('toast', __('audit::screens.export.queued'));
    }
}
