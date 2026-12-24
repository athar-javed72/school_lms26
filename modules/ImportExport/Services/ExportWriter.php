<?php

declare(strict_types=1);

namespace Modules\ImportExport\Services;

use Generator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Excel;
use Modules\Core\Contracts\ImportExport\ExportDefinition;
use Modules\Core\Data\ImportExport\ExportColumn;
use Modules\Core\Data\ImportExport\ExportContext;
use Modules\Core\Enums\FilePurpose;
use Modules\Core\Enums\FileScanStatus;
use Modules\Core\Models\FileAttachment;
use Modules\Core\Models\StoredFile;
use Modules\Core\Services\PiiMasker;
use Modules\ImportExport\Enums\ExportFormat;
use Modules\ImportExport\Exports\GenericExport;
use Modules\ImportExport\Models\ExportJob;
use Modules\Organization\Models\Organization;

final class ExportWriter
{
    public function __construct(
        private readonly Excel $excel,
        private readonly PiiMasker $piiMasker,
    ) {}

    /**
     * @return array{file: StoredFile, row_count: int}
     */
    public function write(ExportJob $job, ExportDefinition $definition, ExportContext $context): array
    {
        $columns = $definition->columns();
        $headings = array_map(
            static fn (ExportColumn $col): string => $col->label($context->locale),
            $columns,
        );

        $filters = $definition->normalizeFilters(
            $job->filters,
            $context,
        );

        $query = $definition->query($filters, $context);
        $rowCount = 0;

        $rows = (function () use ($query, $definition, $columns, $context, &$rowCount): Generator {
            foreach ($query->lazy(250) as $record) {
                /** @var Model $record */
                $rowCount++;
                $rawRow = $definition->mapRow($record, $context);
                $output = [];

                foreach ($columns as $column) {
                    $value = $rawRow[$column->key] ?? null;
                    $output[] = $this->maskCell($value, $column, $context);
                }

                yield $output;
            }
        })();

        $writerType = $job->format === ExportFormat::Csv ? Excel::CSV : Excel::XLSX;
        $ext = $job->format === ExportFormat::Csv ? 'csv' : 'xlsx';
        $bytes = $this->excel->raw(new GenericExport($headings, $rows), $writerType);

        $orgUuid = Organization::query()->whereKey($job->organization_id)->value('uuid');
        $orgSegment = is_string($orgUuid) && $orgUuid !== '' ? $orgUuid : (string) $job->organization_id;
        $ulid = (string) Str::ulid();
        $now = now('UTC');
        $disk = (string) config('uploads.disk', 'private');
        $path = sprintf('org/%s/import-export/%s/%s/%s.%s', $orgSegment, $now->format('Y'), $now->format('m'), $ulid, $ext);

        Storage::disk($disk)->put($path, $bytes);

        /** @var StoredFile $storedFile */
        $storedFile = StoredFile::query()->create([
            'uuid' => $ulid,
            'disk' => $disk,
            'path' => $path,
            'original_name' => "{$job->export_type}-{$now->format('Ymd-His')}.{$ext}",
            'mime_type' => $job->format->mimeType(),
            'size_bytes' => strlen($bytes),
            'checksum_sha256' => hash('sha256', $bytes),
            'scan_status' => FileScanStatus::Clean,
            'purpose' => FilePurpose::Export,
            'created_by' => $job->user_id,
            'updated_by' => $job->user_id,
        ]);

        FileAttachment::query()->create([
            'stored_file_id' => $storedFile->id,
            'attachable_type' => $job->getMorphClass(),
            'attachable_id' => $job->id,
            'collection' => 'export',
            'sort_order' => 0,
            'created_by' => $job->user_id,
            'updated_by' => $job->user_id,
        ]);

        return [
            'file' => $storedFile,
            'row_count' => $rowCount,
        ];
    }

    private function maskCell(mixed $value, ExportColumn $column, ExportContext $context): mixed
    {
        if ($value === null || $value === '' || $column->maskType === null) {
            return $value;
        }

        if ($column->maskType === 'payload_mask') {
            return is_string($value) ? $value : (string) json_encode($value, JSON_UNESCAPED_UNICODE);
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        $stringValue = is_scalar($value) ? (string) $value : (string) json_encode($value, JSON_UNESCAPED_UNICODE);
        $allowed = $context->canViewFull($column->fullViewPermission);

        if ($allowed) {
            return $stringValue;
        }

        return match ($column->maskType) {
            'cnic' => $this->piiMasker->maskCnic($stringValue),
            'phone' => $this->piiMasker->maskPhone($stringValue),
            'account' => $this->piiMasker->maskGeneric($stringValue, 0, 4),
            default => $this->piiMasker->maskGeneric($stringValue, 0, 0),
        };
    }
}
