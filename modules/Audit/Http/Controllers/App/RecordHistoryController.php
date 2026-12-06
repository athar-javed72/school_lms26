<?php

declare(strict_types=1);

namespace Modules\Audit\Http\Controllers\App;

use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Audit\Models\AuditLog;
use Modules\Core\Contracts\Authorization\PermissionChecker;
use Modules\Core\Contracts\History\RecordHistoryRegistry;
use Modules\Core\Tenancy\Tenancy;

final class RecordHistoryController extends Controller
{
    public function show(Request $request, string $type, string $record, RecordHistoryRegistry $registry, PermissionChecker $permissions): View
    {
        $this->authorize('viewHistory', AuditLog::class);

        $subject = $registry->find($type);
        abort_if($subject === null, 404);

        $model = $subject->findByUuid($record);
        abort_if($model === null, 404);

        $user = $request->user();
        abort_if($user === null || ! $permissions->can($user, $subject->viewPermission(), null, $model), 403);

        $organizationId = Tenancy::current()->requireOrganization();
        $logs = AuditLog::query()
            ->where('organization_id', $organizationId)
            ->where('auditable_type', $type)
            ->where('auditable_uuid', $record)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();

        return view('audit::app.record-history.show', [
            'type' => $type,
            'record' => $record,
            'logs' => $logs,
        ]);
    }
}
