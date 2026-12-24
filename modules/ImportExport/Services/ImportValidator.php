<?php

declare(strict_types=1);

namespace Modules\ImportExport\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Contracts\ImportExport\ImportDefinition;
use Modules\Core\Data\ImportExport\ImportColumn;
use Modules\Core\Data\ImportExport\ImportContext;
use Modules\Core\Models\StoredFile;
use Modules\ImportExport\Enums\ImportJobRowStatus;
use Modules\ImportExport\Enums\ImportJobStatus;
use Modules\ImportExport\Models\ImportJob;
use Modules\ImportExport\Models\ImportJobRow;
use Throwable;

final class ImportValidator
{
    public function __construct(
        private readonly SpreadsheetReader $reader,
        private readonly DuplicateDetector $duplicates,
    ) {}

    public function validate(ImportJob $job, ImportDefinition $definition): ImportJob
    {
        $job->status = ImportJobStatus::Validating;
        $job->started_at = now('UTC')->toImmutable();
        $job->save();

        $this->duplicates->reset();

        $storedFile = $job->storedFile;
        if (! $storedFile instanceof StoredFile) {
            return $this->markFailed($job);
        }

        $localPath = null;
        $tempCreated = false;
        $previousLocale = app()->getLocale();

        try {
            $disk = Storage::disk($storedFile->disk);
            if (! $disk->exists($storedFile->path)) {
                return $this->markFailed($job);
            }

            $extension = strtolower(pathinfo($storedFile->original_name, PATHINFO_EXTENSION));
            if ($extension === '') {
                $extension = strtolower(pathinfo($storedFile->path, PATHINFO_EXTENSION));
            }

            $diskPath = $disk->path($storedFile->path);
            if (is_file($diskPath)) {
                $localPath = $diskPath;
            } else {
                $tmp = tempnam(sys_get_temp_dir(), 'imx_');
                if ($tmp === false) {
                    return $this->markFailed($job);
                }
                $contents = $disk->get($storedFile->path);
                file_put_contents($tmp, $contents ?? '');
                $localPath = $tmp;
                $tempCreated = true;
            }

            $inspection = $this->reader->inspect($localPath, $extension, $definition, sampleRows: 0);
            $headers = $inspection['headers'];

            $columnMapping = $job->column_mapping;

            $indexToTarget = [];
            foreach ($headers as $idx => $header) {
                $trimmedHeader = trim($header);
                $target = $columnMapping[$trimmedHeader] ?? null;
                if (is_string($target) && $target !== '') {
                    $indexToTarget[$idx] = $target;
                }
            }

            /** @var array<string, ImportColumn> $columnDefs */
            $columnDefs = [];
            foreach ($definition->columns() as $col) {
                $columnDefs[$col->key] = $col;
            }

            $options = $job->options;
            $options['headers'] = $headers;
            $job->options = $options;
            $job->save();

            $locale = is_string($options['locale'] ?? null) && $options['locale'] === 'ur' ? 'ur' : 'en';
            app()->setLocale($locale);

            $context = new ImportContext(
                organizationId: (int) $job->organization_id,
                branchId: $job->branch_id,
                userId: (int) $job->user_id,
                importJobId: (int) $job->id,
                importJobUuid: $job->uuid,
                dateFormat: is_string($options['date_format'] ?? null) ? $options['date_format'] : 'Y-m-d',
                duplicateMode: is_string($options['duplicate_mode'] ?? null) ? $options['duplicate_mode'] : 'skip',
                updateExisting: (bool) ($options['update_existing'] ?? false) && $definition->supportsUpdateMode(),
                locale: $locale,
                options: $options,
            );

            ImportJobRow::query()
                ->where('import_job_id', $job->id)
                ->delete();

            $chunkSize = max(1, (int) config('import_export.chunk_size', 200));
            $buffer = [];
            $now = now('UTC')->format('Y-m-d H:i:s');

            $totalRows = 0;
            $validRows = 0;
            $warningRows = 0;
            $errorRows = 0;

            foreach ($this->reader->dataRows($localPath, $extension, $definition) as $rawRow) {
                $totalRows++;
                $mappedRow = [];
                $rawByHeader = [];
                $errors = [];
                $warnings = [];
                $duplicateScope = null;

                foreach ($headers as $idx => $header) {
                    $headerName = trim($header);
                    if ($headerName !== '') {
                        $rawByHeader[$headerName] = $rawRow['values'][$idx] ?? null;
                    }
                }

                $formulaSet = array_flip($rawRow['formula_indices']);
                foreach ($indexToTarget as $idx => $targetKey) {
                    $value = $rawRow['values'][$idx] ?? null;
                    $mappedRow[$targetKey] = $value;

                    if (isset($formulaSet[$idx])) {
                        $colLabel = isset($columnDefs[$targetKey])
                            ? $columnDefs[$targetKey]->label($locale)
                            : $targetKey;
                        $errors[] = [
                            'column' => $targetKey,
                            'message' => __('import_export::errors.formula_rejected', ['column' => $colLabel], $locale),
                        ];
                    }
                }

                $columnErrors = [];
                foreach ($columnDefs as $key => $colDef) {
                    $value = $mappedRow[$key] ?? null;
                    $columnErrors[$key] = $this->validateColumnValue($colDef, $value, $context->dateFormat, $locale);
                }

                $result = $definition->validateRow($mappedRow, $context);
                $definitionErrorColumns = [];
                foreach ($result->errors as $err) {
                    if (is_string($err['column'] ?? null)) {
                        $definitionErrorColumns[$err['column']] = true;
                    }
                }

                foreach ($columnErrors as $key => $colErrs) {
                    foreach ($colErrs as $err) {
                        if (($err['code'] ?? null) === 'invalid_enum' && isset($definitionErrorColumns[$key])) {
                            continue;
                        }
                        $errors[] = [
                            'column' => $err['column'],
                            'message' => $err['message'],
                        ];
                    }
                }

                $errors = array_merge($errors, $result->errors);
                $warnings = array_merge($warnings, $result->warnings);

                $normalized = $result->normalizedData !== [] ? $result->normalizedData : $mappedRow;

                if ($errors === []) {
                    $duplicate = $this->duplicates->detect($definition, $normalized, $rawRow['row_number'], $context);
                    if ($duplicate !== null) {
                        $duplicateScope = $duplicate->scope;
                        if ($context->updateExisting && $duplicate->scope === 'database') {
                            $warnings[] = [
                                'column' => $duplicate->key,
                                'message' => $duplicate->message,
                            ];
                        } else {
                            $errors[] = [
                                'column' => $duplicate->key,
                                'message' => $duplicate->message,
                            ];
                        }
                    }
                }

                $status = match (true) {
                    $errors !== [] => ImportJobRowStatus::Error,
                    $warnings !== [] => ImportJobRowStatus::Warning,
                    default => ImportJobRowStatus::Valid,
                };

                if ($status === ImportJobRowStatus::Error) {
                    $errorRows++;
                } else {
                    $validRows++;
                    if ($status === ImportJobRowStatus::Warning) {
                        $warningRows++;
                    }
                }

                $buffer[] = [
                    'organization_id' => (int) $job->organization_id,
                    'import_job_id' => (int) $job->id,
                    'row_number' => $rawRow['row_number'],
                    'status' => $status->value,
                    'data' => (string) json_encode([
                        'mapped' => $normalized,
                        'display' => $result->displayData,
                        'raw' => $rawByHeader,
                    ], JSON_UNESCAPED_UNICODE),
                    'messages' => (string) json_encode([
                        'errors' => $errors,
                        'warnings' => $warnings,
                        'duplicate_scope' => $duplicateScope,
                    ], JSON_UNESCAPED_UNICODE),
                    'created_by' => (int) $job->user_id,
                    'updated_by' => (int) $job->user_id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                if (count($buffer) >= $chunkSize) {
                    ImportJobRow::query()->insert($buffer);
                    $buffer = [];
                }
            }

            if ($buffer !== []) {
                ImportJobRow::query()->insert($buffer);
            }

            $job->total_rows = $totalRows;
            $job->valid_rows = $validRows;
            $job->warning_rows = $warningRows;
            $job->error_rows = $errorRows;
            $job->imported_rows = 0;
            $job->status = ImportJobStatus::Validated;
            $job->finished_at = now('UTC')->toImmutable();
            $job->save();

            return $job;
        } catch (Throwable $e) {
            $options = $job->options;
            $options['failure_message'] = $e->getMessage();
            $job->options = $options;
            $this->markFailed($job);

            throw $e;
        } finally {
            app()->setLocale($previousLocale);
            if ($tempCreated && is_string($localPath) && is_file($localPath)) {
                @unlink($localPath);
            }
        }
    }

    /**
     * @return list<array{column: string|null, message: string, code?: string}>
     */
    private function validateColumnValue(
        ImportColumn $col,
        mixed $value,
        string $dateFormat,
        string $locale,
    ): array {
        $errors = [];
        $text = is_scalar($value) ? trim((string) $value) : '';
        $label = $col->label($locale);

        if ($text === '') {
            if ($col->required) {
                $errors[] = [
                    'column' => $col->key,
                    'message' => (string) __('import_export::errors.required_field', ['column' => $label], $locale),
                ];
            }

            return $errors;
        }

        if ($col->type === 'email' && filter_var($text, FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = [
                'column' => $col->key,
                'message' => (string) __('import_export::errors.invalid_email', ['column' => $label], $locale),
            ];
        }

        if ($col->type === 'integer' && preg_match('/^-?\d+$/', $text) !== 1) {
            $errors[] = [
                'column' => $col->key,
                'message' => (string) __('import_export::errors.invalid_integer', ['column' => $label], $locale),
            ];
        }

        if ($col->type === 'boolean' && ! in_array(strtolower($text), ['1', '0', 'yes', 'no', 'true', 'false'], true)) {
            $errors[] = [
                'column' => $col->key,
                'message' => (string) __('import_export::errors.invalid_boolean', ['column' => $label], $locale),
            ];
        }

        if ($col->type === 'enum' && $col->allowedValues !== [] && ! in_array($text, $col->allowedValues, true)) {
            $errors[] = [
                'column' => $col->key,
                'code' => 'invalid_enum',
                'message' => (string) __('import_export::errors.invalid_enum', [
                    'column' => $label,
                    'value' => $text,
                ], $locale),
            ];
        }

        if ($col->type === 'date') {
            $parsed = CarbonImmutable::createFromFormat('!'.$dateFormat, $text);
            if ($parsed === null || $parsed->format($dateFormat) !== $text) {
                $errors[] = [
                    'column' => $col->key,
                    'message' => (string) __('import_export::errors.invalid_date', [
                        'column' => $label,
                        'format' => $dateFormat,
                    ], $locale),
                ];
            }
        }

        return $errors;
    }

    private function markFailed(ImportJob $job): ImportJob
    {
        $job->status = ImportJobStatus::Failed;
        $job->finished_at = now('UTC')->toImmutable();
        $job->save();

        return $job;
    }
}
