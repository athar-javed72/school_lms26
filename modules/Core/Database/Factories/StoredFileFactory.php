<?php

declare(strict_types=1);

namespace Modules\Core\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Core\Enums\FilePurpose;
use Modules\Core\Enums\FileScanStatus;
use Modules\Core\Models\StoredFile;
use Modules\Core\Tenancy\Tenancy;

/**
 * @extends Factory<StoredFile>
 */
final class StoredFileFactory extends Factory
{
    protected $model = StoredFile::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $ulid = (string) Str::ulid();
        $orgUuid = Tenancy::current()->organizationUuid ?? (string) Str::ulid();
        $now = now();

        return [
            'uuid' => $ulid,
            'disk' => 'private',
            'path' => sprintf('org/%s/core/%s/%s/%s.pdf', $orgUuid, $now->format('Y'), $now->format('m'), $ulid),
            'original_name' => 'document-'.Str::lower(Str::random(6)).'.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 1024,
            'checksum_sha256' => hash('sha256', $ulid),
            'image_width' => null,
            'image_height' => null,
            'scan_status' => FileScanStatus::Skipped,
            'purpose' => FilePurpose::Document,
        ];
    }
}
