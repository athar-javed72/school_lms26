<?php

declare(strict_types=1);

namespace Modules\ImportExport\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Modules\Core\Contracts\Authorization\PermissionChecker;
use Modules\Core\Models\StoredFile;
use Modules\Core\Services\FileStorageService;
use Modules\Identity\Models\User;
use Modules\ImportExport\Actions\CommitImportJob;
use Modules\ImportExport\Actions\CreateImportJob;
use Modules\ImportExport\Actions\StartImportValidation;
use Modules\ImportExport\Enums\ImportJobRowStatus;
use Modules\ImportExport\Enums\ImportJobStatus;
use Modules\ImportExport\Http\Requests\App\MapImportColumnsRequest;
use Modules\ImportExport\Http\Requests\App\UploadImportRequest;
use Modules\ImportExport\Models\ImportJob;
use Modules\ImportExport\Models\ImportJobRow;
use Modules\ImportExport\Models\ImportMapping;
use Modules\ImportExport\Services\ColumnMapper;
use Modules\ImportExport\Services\ImportRegistry;

final class ImportController extends Controller
{
    public function create(Request $request, ImportRegistry $registry, PermissionChecker $permissions): View
    {
        $user = $request->user();
        abort_if($user === null, 403);

        $selectedType = $request->query('type');
        $selectedTypeKey = is_string($selectedType) && $selectedType !== '' ? $selectedType : null;

        if ($selectedTypeKey !== null) {
            $this->authorize('create', [ImportJob::class, $selectedTypeKey]);
        } else {
            $this->authorize('create', ImportJob::class);
        }

        $allowedTypes = $registry->allowedFor($user, $permissions);
        $activeDefinition = $selectedTypeKey !== null && $registry->has($selectedTypeKey)
            ? $registry->get($selectedTypeKey)
            : ($allowedTypes[0] ?? null);

        return view('import_export::app.import-jobs.create', [
            'allowedTypes' => $allowedTypes,
            'activeDefinition' => $activeDefinition,
            'maxBytes' => (int) config('uploads.max_bytes.import', 20 * 1024 * 1024),
        ]);
    }

    public function store(UploadImportRequest $request, CreateImportJob $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var string $type */
        $type = $request->validated('import_type');
        /** @var UploadedFile $file */
        $file = $request->file('file');

        $job = $action->execute($user, $type, $file, app()->getLocale());

        return redirect()->route('app.import_export.import_jobs.map', $job);
    }

    public function map(
        Request $request,
        ImportJob $importJob,
        ImportRegistry $registry,
        ColumnMapper $columnMapper,
    ): View {
        $this->authorize('manage', $importJob);

        $definition = $registry->get($importJob->import_type);
        $options = $importJob->options;

        /** @var list<string> $headers */
        $headers = isset($options['headers']) && is_array($options['headers'])
            ? array_values(array_map('strval', $options['headers']))
            : [];

        /** @var list<list<string>> $samples */
        $samples = isset($options['samples']) && is_array($options['samples'])
            ? $options['samples']
            : [];

        /** @var list<string>|null $keyRow */
        $keyRow = isset($options['key_row']) && is_array($options['key_row'])
            ? array_values(array_map('strval', $options['key_row']))
            : null;

        $savedMappings = ImportMapping::query()
            ->where('import_type', $importJob->import_type)
            ->orderBy('name')
            ->get();

        $selectedMapping = null;
        $mappingUuid = $request->query('mapping');
        if (is_string($mappingUuid) && $mappingUuid !== '') {
            $selectedMapping = $savedMappings->firstWhere('uuid', $mappingUuid);
        }

        $currentMapping = $selectedMapping instanceof ImportMapping
            ? $columnMapper->autoMap($definition, $headers, $keyRow, $selectedMapping->mapping)
            : ($importJob->column_mapping !== []
                ? $importJob->column_mapping
                : $columnMapper->autoMap($definition, $headers, $keyRow));

        $sampleByHeader = [];
        foreach ($headers as $idx => $header) {
            $sampleByHeader[$header] = $samples[0][$idx] ?? '';
        }

        $requiredKeys = [];
        foreach ($definition->columns() as $col) {
            if ($col->required) {
                $requiredKeys[$col->key] = $col->label();
            }
        }

        return view('import_export::app.import-jobs.map', [
            'job' => $importJob->loadMissing('storedFile'),
            'definition' => $definition,
            'headers' => $headers,
            'sampleByHeader' => $sampleByHeader,
            'mapping' => $currentMapping,
            'savedMappings' => $savedMappings,
            'selectedMapping' => $selectedMapping,
            'requiredKeys' => $requiredKeys,
            'missingRequired' => $columnMapper->missingRequiredColumns($definition, $currentMapping),
            'dateFormats' => config('import_export.date_formats', ['Y-m-d', 'd-m-Y', 'd/m/Y', 'm/d/Y', 'd M Y']),
            'selectedDateFormat' => is_string($options['date_format'] ?? null) ? $options['date_format'] : 'Y-m-d',
        ]);
    }

    public function validateColumns(
        MapImportColumnsRequest $request,
        ImportJob $importJob,
        StartImportValidation $action,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        /** @var array<string, string|null> $mapping */
        $mapping = $request->validated('mapping');

        $mappingId = null;
        $mappingUuid = $request->validated('import_mapping_uuid');
        if (is_string($mappingUuid) && $mappingUuid !== '') {
            $found = ImportMapping::query()->where('uuid', $mappingUuid)->value('id');
            $mappingId = is_numeric($found) ? (int) $found : null;
        }

        $saveName = $request->validated('save_mapping_name');

        $action->execute(
            actor: $user,
            job: $importJob,
            columnMapping: $mapping,
            dateFormat: (string) $request->validated('date_format'),
            duplicateMode: (string) ($request->validated('duplicate_mode') ?? 'skip'),
            updateExisting: (bool) ($request->validated('update_existing') ?? false),
            importMappingId: $mappingId,
            saveMappingName: is_string($saveName) && $saveName !== '' ? $saveName : null,
            locale: app()->getLocale(),
        );

        return redirect()->route('app.import_export.import_jobs.preview', $importJob);
    }

    public function preview(ImportJob $importJob, ImportRegistry $registry): View
    {
        $this->authorize('manage', $importJob);

        $definition = $registry->get($importJob->import_type);
        $limit = (int) config('import_export.preview_limit', 50);
        $columnLabels = [];
        foreach ($definition->columns() as $col) {
            $columnLabels[$col->key] = $col->label();
        }

        $validPreview = ImportJobRow::query()
            ->where('import_job_id', $importJob->id)
            ->where('status', ImportJobRowStatus::Valid)
            ->orderBy('row_number')
            ->limit($limit)
            ->get();

        $warningPreview = ImportJobRow::query()
            ->where('import_job_id', $importJob->id)
            ->where('status', ImportJobRowStatus::Warning)
            ->orderBy('row_number')
            ->limit($limit)
            ->get();

        $errorPreview = ImportJobRow::query()
            ->where('import_job_id', $importJob->id)
            ->where('status', ImportJobRowStatus::Error)
            ->orderBy('row_number')
            ->limit($limit)
            ->get();

        $duplicateRows = ImportJobRow::query()
            ->where('import_job_id', $importJob->id)
            ->whereNotNull('messages->duplicate_scope')
            ->orderBy('row_number')
            ->limit($limit)
            ->get();

        return view('import_export::app.import-jobs.preview', [
            'job' => $importJob->loadMissing(['storedFile', 'errorFile', 'bulkOperation']),
            'definition' => $definition,
            'validRows' => $validPreview,
            'warningRows' => $warningPreview,
            'errorRows' => $errorPreview,
            'duplicateRows' => $duplicateRows,
            'previewLimit' => $limit,
            'columnLabels' => $columnLabels,
        ]);
    }

    public function commit(
        Request $request,
        ImportJob $importJob,
        CommitImportJob $action,
    ): RedirectResponse {
        $this->authorize('manage', $importJob);

        /** @var User $user */
        $user = $request->user();
        $job = $action->execute($user, $importJob);

        if ($job->bulkOperation !== null && $job->status === ImportJobStatus::Importing) {
            return redirect()
                ->route('app.import_export.import_jobs.show', $job)
                ->with('toast', __('import_export::screens.commit_started'));
        }

        return redirect()->route('app.import_export.import_jobs.show', $job);
    }

    public function show(Request $request, ImportJob $importJob, ImportRegistry $registry): View
    {
        $this->authorize('view', $importJob);

        $definition = $registry->get($importJob->import_type);
        $columnLabels = [];
        foreach ($definition->columns() as $col) {
            $columnLabels[$col->key] = $col->label();
        }
        $statusFilter = $request->query('status');
        $rowsQuery = ImportJobRow::query()
            ->where('import_job_id', $importJob->id)
            ->orderBy('row_number');

        if (is_string($statusFilter) && $statusFilter !== '') {
            $parsedStatus = ImportJobRowStatus::tryFrom($statusFilter);
            if ($parsedStatus !== null) {
                $rowsQuery->where('status', $parsedStatus);
            }
        }

        return view('import_export::app.import-jobs.show', [
            'job' => $importJob->loadMissing(['user', 'storedFile', 'errorFile', 'bulkOperation']),
            'definition' => $definition,
            'rows' => $rowsQuery->paginate(50)->withQueryString(),
            'statusFilter' => is_string($statusFilter) ? $statusFilter : '',
            'canManage' => Gate::allows('manage', $importJob),
            'columnLabels' => $columnLabels,
        ]);
    }

    public function errorFile(Request $request, ImportJob $importJob, FileStorageService $fileStorage): RedirectResponse
    {
        $this->authorize('view', $importJob);

        $file = $importJob->errorFile;
        abort_if(! $file instanceof StoredFile, 404);

        return redirect()->away($fileStorage->temporaryUrl($file, $request->user()));
    }
}
