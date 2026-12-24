<?php

declare(strict_types=1);

namespace Modules\ImportExport\Http\Controllers\App;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Modules\Core\Models\StoredFile;
use Modules\Core\Services\FileStorageService;
use Modules\Identity\Models\User;
use Modules\ImportExport\Actions\QueueExportJob;
use Modules\ImportExport\Enums\ExportFormat;
use Modules\ImportExport\Http\Requests\App\StoreExportJobRequest;
use Modules\ImportExport\Models\ExportJob;

final class ExportController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', ExportJob::class);

        $userId = (int) $request->user()?->getAuthIdentifier();
        $exports = ExportJob::query()
            ->where('user_id', $userId)
            ->orderByDesc('created_at')
            ->paginate(25);

        return view('import_export::app.export-jobs.index', [
            'exports' => $exports,
        ]);
    }

    public function recent(Request $request): JsonResponse
    {
        $this->authorize('viewAny', ExportJob::class);

        $user = $request->user();
        $userId = (int) $user?->getAuthIdentifier();
        $jobs = ExportJob::query()
            ->where('user_id', $userId)
            ->orderByDesc('created_at')
            ->limit(10)
            ->get()
            ->map(static function (ExportJob $job) use ($user): array {
                $downloadable = $job->isDownloadable()
                    && $user !== null
                    && Gate::forUser($user)->allows('download', $job);

                return [
                    'uuid' => $job->uuid,
                    'export_type' => $job->export_type,
                    'format' => strtoupper($job->format->value),
                    'status' => $job->status->value,
                    'status_label' => $job->status->label(),
                    'row_count' => $job->row_count,
                    'expires_at' => $job->expires_at?->toIso8601String(),
                    'downloadable' => $downloadable,
                    'download_url' => $downloadable
                        ? route('app.import_export.export_jobs.download', $job)
                        : null,
                ];
            })
            ->values();

        return response()->json([
            'items' => $jobs,
            'exports_url' => route('app.import_export.export_jobs.index'),
        ]);
    }

    public function store(StoreExportJobRequest $request, QueueExportJob $action): RedirectResponse|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $type = (string) $request->validated('export_type');
        $format = ExportFormat::from((string) $request->validated('format'));
        /** @var array<string, mixed> $filters */
        $filters = $request->validated('filters') ?? [];

        $job = $action->execute($user, $type, $format, $filters, app()->getLocale());

        if ($request->expectsJson()) {
            return response()->json([
                'uuid' => $job->uuid,
                'export_type' => $job->export_type,
                'format' => strtoupper($job->format->value),
                'status' => $job->status->value,
                'status_label' => $job->status->label(),
                'exports_url' => route('app.import_export.export_jobs.index'),
            ], 202);
        }

        return redirect()
            ->route('app.import_export.export_jobs.index')
            ->with('toast', __('import_export::screens.exports.queued'));
    }

    public function download(Request $request, ExportJob $exportJob, FileStorageService $fileStorage): RedirectResponse
    {
        $this->authorize('view', $exportJob);

        if (! $exportJob->isDownloadable() || ! $exportJob->storedFile instanceof StoredFile) {
            abort(410, __('import_export::errors.export_expired'));
        }

        return redirect()->away($fileStorage->temporaryUrl($exportJob->storedFile, $request->user()));
    }
}
