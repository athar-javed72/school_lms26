<?php

declare(strict_types=1);

namespace Modules\ImportExport\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Models\User;
use Modules\ImportExport\Enums\ImportJobStatus;
use Modules\ImportExport\Jobs\ValidateImportFile;
use Modules\ImportExport\Models\ImportJob;
use Modules\ImportExport\Models\ImportMapping;
use Modules\ImportExport\Services\ColumnMapper;
use Modules\ImportExport\Services\ImportRegistry;

final class StartImportValidation
{
    public function __construct(
        private readonly ImportRegistry $registry,
        private readonly ColumnMapper $columnMapper,
        private readonly AuditRecorder $auditRecorder,
    ) {}

    /**
     * @param  array<string, string|null>  $columnMapping
     */
    public function execute(
        User $actor,
        ImportJob $job,
        array $columnMapping,
        string $dateFormat = 'Y-m-d',
        string $duplicateMode = 'skip',
        bool $updateExisting = false,
        ?int $importMappingId = null,
        ?string $saveMappingName = null,
        ?string $locale = null,
    ): ImportJob {
        if (! in_array($job->status, [ImportJobStatus::Uploaded, ImportJobStatus::Mapping, ImportJobStatus::Validated, ImportJobStatus::Failed], true)) {
            throw new DomainRuleViolation(
                errorCode: 'import_export.invalid_state',
                translationKey: 'import_export::errors.invalid_state',
            );
        }

        $definition = $this->registry->get($job->import_type);
        $validKeys = [];
        foreach ($definition->columns() as $col) {
            $validKeys[$col->key] = true;
        }

        $cleanMapping = [];
        foreach ($columnMapping as $header => $target) {
            $headerKey = trim((string) $header);
            if ($headerKey === '') {
                continue;
            }

            if ($target === null || trim($target) === '') {
                $cleanMapping[$headerKey] = null;

                continue;
            }

            $targetKey = trim($target);
            if (! isset($validKeys[$targetKey])) {
                continue;
            }

            $cleanMapping[$headerKey] = $targetKey;
        }

        $options = $job->options;
        $effectiveLocale = $locale !== null
            ? ($locale === 'ur' ? 'ur' : 'en')
            : (is_string($options['locale'] ?? null) && $options['locale'] === 'ur' ? 'ur' : 'en');

        $missing = $this->columnMapper->missingRequiredColumns($definition, $cleanMapping);
        if ($missing !== []) {
            $missingLabels = [];
            foreach ($definition->columns() as $col) {
                if (in_array($col->key, $missing, true)) {
                    $missingLabels[] = $col->label($effectiveLocale);
                }
            }

            throw new DomainRuleViolation(
                errorCode: 'import_export.required_columns_unmapped',
                translationKey: 'import_export::errors.required_columns_unmapped',
                context: ['columns' => implode(', ', $missingLabels !== [] ? $missingLabels : $missing)],
            );
        }

        $allowedFormats = config('import_export.date_formats', ['Y-m-d', 'd-m-Y', 'd/m/Y', 'm/d/Y', 'd M Y']);
        $safeDateFormat = is_array($allowedFormats) && in_array($dateFormat, $allowedFormats, true)
            ? $dateFormat
            : 'Y-m-d';

        $updated = DB::transaction(function () use (
            $actor,
            $job,
            $definition,
            $cleanMapping,
            $safeDateFormat,
            $duplicateMode,
            $updateExisting,
            $importMappingId,
            $saveMappingName,
            $effectiveLocale,
        ): ImportJob {
            $savedMappingId = $importMappingId;
            if ($saveMappingName !== null && trim($saveMappingName) !== '') {
                $saved = $this->columnMapper->saveMapping(
                    importType: $job->import_type,
                    name: trim($saveMappingName),
                    mapping: $cleanMapping,
                    userId: (int) $actor->id,
                );
                $savedMappingId = (int) $saved->id;
            } elseif ($savedMappingId !== null) {
                ImportMapping::query()->whereKey($savedMappingId)->firstOrFail();
            }

            $options = $job->options;
            $options['date_format'] = $safeDateFormat;
            $options['duplicate_mode'] = in_array($duplicateMode, ['skip', 'update'], true) ? $duplicateMode : 'skip';
            $options['update_existing'] = $updateExisting && $definition->supportsUpdateMode();
            $options['locale'] = $effectiveLocale;

            $job->import_mapping_id = $savedMappingId;
            $job->column_mapping = $cleanMapping;
            $job->options = $options;
            $job->status = ImportJobStatus::Validating;
            $job->updated_by = (int) $actor->id;
            $job->save();

            $this->auditRecorder->record(new AuditEntry(
                action: 'import_export.import_job.validation_started',
                module: 'import_export',
                auditableType: 'import_job',
                auditableId: (int) $job->id,
                auditableUuid: $job->uuid,
                newValues: [
                    'column_mapping' => $cleanMapping,
                    'date_format' => $safeDateFormat,
                    'duplicate_mode' => $options['duplicate_mode'],
                ],
                metadata: [
                    'organization_id' => (int) $job->organization_id,
                    'import_job_id' => (int) $job->id,
                ],
            ));

            return $job;
        });

        ValidateImportFile::dispatch((int) $updated->id)->afterCommit();

        return $updated;
    }
}
