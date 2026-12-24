<?php

declare(strict_types=1);

namespace Modules\ImportExport\Actions;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Enums\FilePurpose;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Models\FileAttachment;
use Modules\Core\Models\StoredFile;
use Modules\Core\Services\FileStorageService;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Models\User;
use Modules\ImportExport\Enums\ImportJobStatus;
use Modules\ImportExport\Models\ImportJob;
use Modules\ImportExport\Services\ColumnMapper;
use Modules\ImportExport\Services\ImportRegistry;
use Modules\ImportExport\Services\SpreadsheetReader;
use Modules\ImportExport\Services\SpreadsheetSecurityGuard;

final class CreateImportJob
{
    public function __construct(
        private readonly ImportRegistry $registry,
        private readonly FileStorageService $fileStorage,
        private readonly SpreadsheetSecurityGuard $securityGuard,
        private readonly SpreadsheetReader $reader,
        private readonly ColumnMapper $columnMapper,
        private readonly AuditRecorder $auditRecorder,
    ) {}

    public function execute(User $actor, string $importType, UploadedFile $file, string $locale = 'en'): ImportJob
    {
        if (! $this->registry->has($importType)) {
            throw new DomainRuleViolation(
                errorCode: 'import_export.unknown_import_type',
                translationKey: 'import_export::errors.unknown_import_type',
            );
        }

        $definition = $this->registry->get($importType);
        $realPath = $file->getRealPath();
        $extension = strtolower($file->getClientOriginalExtension());

        if ($realPath === false || ! is_file($realPath)) {
            throw new DomainRuleViolation(
                errorCode: 'core.invalid_file_type',
                translationKey: 'core::errors.invalid_file_type',
            );
        }

        // Security check before persisting the uploaded file.
        $this->securityGuard->assertSafe($realPath, $extension);

        $inspection = $this->reader->inspect($realPath, $extension, $definition, sampleRows: 5);
        $maxRows = (int) config('import_export.max_rows', 20000);
        if ($inspection['total_rows'] > $maxRows) {
            throw new DomainRuleViolation(
                errorCode: 'import_export.row_limit_exceeded',
                translationKey: 'import_export::errors.row_limit_exceeded',
                context: ['max_rows' => $maxRows],
            );
        }

        $organizationId = Tenancy::current()->requireOrganization();
        $branchId = Tenancy::current()->activeBranchId;
        $autoMapping = $this->columnMapper->autoMap($definition, $inspection['headers'], $inspection['key_row']);

        $storedFile = $this->fileStorage->store(
            file: $file,
            purpose: FilePurpose::Import,
            module: 'import_export',
        );

        try {
            return DB::transaction(function () use (
                $actor,
                $importType,
                $branchId,
                $storedFile,
                $autoMapping,
                $inspection,
                $locale,
                $organizationId,
            ): ImportJob {
                /** @var ImportJob $job */
                $job = ImportJob::query()->create([
                    'import_type' => $importType,
                    'user_id' => (int) $actor->id,
                    'branch_id' => $branchId,
                    'stored_file_id' => (int) $storedFile->id,
                    'column_mapping' => $autoMapping,
                    'options' => [
                        'headers' => $inspection['headers'],
                        'key_row' => $inspection['key_row'],
                        'samples' => $inspection['samples'],
                        'date_format' => 'Y-m-d',
                        'duplicate_mode' => 'skip',
                        'update_existing' => false,
                        'locale' => $locale === 'ur' ? 'ur' : 'en',
                    ],
                    'status' => ImportJobStatus::Mapping,
                    'total_rows' => $inspection['total_rows'],
                    'created_by' => (int) $actor->id,
                    'updated_by' => (int) $actor->id,
                ]);

                FileAttachment::query()->create([
                    'stored_file_id' => (int) $storedFile->id,
                    'attachable_type' => $job->getMorphClass(),
                    'attachable_id' => (int) $job->id,
                    'collection' => 'source_file',
                    'sort_order' => 0,
                    'created_by' => (int) $actor->id,
                    'updated_by' => (int) $actor->id,
                ]);

                $this->auditRecorder->record(new AuditEntry(
                    action: 'import_export.import_job.uploaded',
                    module: 'import_export',
                    auditableType: 'import_job',
                    auditableId: (int) $job->id,
                    auditableUuid: $job->uuid,
                    newValues: [
                        'import_type' => $job->import_type,
                        'original_name' => $storedFile->original_name,
                        'total_rows' => $job->total_rows,
                        'scan_status' => $storedFile->scan_status->value,
                    ],
                    metadata: [
                        'organization_id' => $organizationId,
                        'import_job_id' => (int) $job->id,
                    ],
                ));

                return $job;
            });
        } catch (\Throwable $e) {
            Storage::disk($storedFile->disk)->delete($storedFile->path);
            StoredFile::query()->whereKey($storedFile->id)->delete();
            throw $e;
        }
    }
}
