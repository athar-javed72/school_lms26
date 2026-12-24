<?php

declare(strict_types=1);

namespace Modules\ImportExport\Http\Controllers\App;

use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\ImportExport\Enums\ImportJobStatus;
use Modules\ImportExport\Models\ImportJob;
use Modules\ImportExport\Services\ImportRegistry;

final class ImportHistoryController extends Controller
{
    public function index(Request $request, ImportRegistry $registry): View
    {
        $this->authorize('viewAny', ImportJob::class);

        $query = ImportJob::query()
            ->with(['user', 'storedFile', 'errorFile', 'bulkOperation'])
            ->orderByDesc('created_at');

        if ($request->filled('type')) {
            $query->where('import_type', (string) $request->query('type'));
        }

        if ($request->filled('status')) {
            $status = ImportJobStatus::tryFrom((string) $request->query('status'));
            if ($status !== null) {
                $query->where('status', $status);
            }
        }

        return view('import_export::app.import-jobs.index', [
            'jobs' => $query->paginate(25)->withQueryString(),
            'types' => $registry->all(),
            'statuses' => ImportJobStatus::cases(),
            'filters' => $request->only(['type', 'status']),
        ]);
    }
}
