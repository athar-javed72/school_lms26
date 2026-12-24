<?php

declare(strict_types=1);

namespace Modules\ImportExport\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Excel;
use Modules\Core\Enums\FilePurpose;
use Modules\Core\Enums\FileScanStatus;
use Modules\Core\Models\FileAttachment;
use Modules\Core\Models\StoredFile;
use Modules\ImportExport\Enums\ImportJobRowStatus;
use Modules\ImportExport\Exports\ErrorRowsExport;
use Modules\ImportExport\Models\ImportJob;
use Modules\ImportExport\Models\ImportJobRow;
use Modules\Organization\Models\Organization;

final class ErrorFileBuilder
{
    public function __construct(
        private readonly Excel $excel,
    ) {}

    public function build(ImportJob $job): ?StoredFile
    {
        $errorRows = ImportJobRow::query()
            ->where('import_job_id', $job->id)
            ->where('status', ImportJobRowStatus::Error)
            ->orderBy('row_number')
            ->get();

        if ($errorRows->isEmpty()) {
            return null;
        }

        $options = $job->options;
        /** @var list<string> $headers */
        $headers = isset($options['headers']) && is_array($options['headers'])
            ? array_values(array_map('strval', $options['headers']))
            : [];

        if ($headers === []) {
            $firstData = $errorRows->first()->data;
            $raw = is_array($firstData['raw'] ?? null) ? $firstData['raw'] : $firstData['mapped'];
            if (is_array($raw)) {
                $headers = array_map('strval', array_keys($raw));
            }
        }

        $locale = is_string($options['locale'] ?? null) && $options['locale'] === 'ur' ? 'ur' : 'en';
        $exportHeaders = array_merge($headers, [
            (string) __('import_export::screens.show.row_number', [], $locale),
            (string) __('import_export::screens.history.columns.errors', [], $locale),
        ]);
        $rows = [];

        foreach ($errorRows as $row) {
            $data = $row->data;
            $raw = is_array($data['raw'] ?? null) ? $data['raw'] : (is_array($data['mapped'] ?? null) ? $data['mapped'] : []);

            $messages = is_array($row->messages) ? $row->messages : [];
            $errorMessages = [];
            foreach (($messages['errors'] ?? []) as $err) {
                if (is_array($err) && isset($err['message'])) {
                    $errorMessages[] = (string) $err['message'];
                } elseif (is_string($err)) {
                    $errorMessages[] = $err;
                }
            }

            $line = [];
            foreach ($headers as $header) {
                $line[] = $raw[$header] ?? '';
            }
            $line[] = $row->row_number;
            $line[] = implode(' | ', $errorMessages);
            $rows[] = $line;
        }

        $bytes = $this->excel->raw(new ErrorRowsExport($exportHeaders, $rows), Excel::XLSX);

        $orgUuid = Organization::query()->whereKey($job->organization_id)->value('uuid');
        $orgSegment = is_string($orgUuid) && $orgUuid !== '' ? $orgUuid : (string) $job->organization_id;
        $ulid = (string) Str::ulid();
        $now = now('UTC');
        $disk = (string) config('uploads.disk', 'private');
        $path = sprintf('org/%s/import-export/%s/%s/%s.xlsx', $orgSegment, $now->format('Y'), $now->format('m'), $ulid);

        Storage::disk($disk)->put($path, $bytes);

        /** @var StoredFile $storedFile */
        $storedFile = StoredFile::query()->create([
            'uuid' => $ulid,
            'disk' => $disk,
            'path' => $path,
            'original_name' => "{$job->import_type}-errors-{$job->uuid}.xlsx",
            'mime_type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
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
            'collection' => 'error_file',
            'sort_order' => 0,
            'created_by' => $job->user_id,
            'updated_by' => $job->user_id,
        ]);

        return $storedFile;
    }
}
