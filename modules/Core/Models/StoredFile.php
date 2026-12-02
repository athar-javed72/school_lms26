<?php

declare(strict_types=1);

namespace Modules\Core\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Core\Concerns\HasPublicUlid;
use Modules\Core\Database\Factories\StoredFileFactory;
use Modules\Core\Enums\FilePurpose;
use Modules\Core\Enums\FileScanStatus;
use Modules\Core\Tenancy\BelongsToOrganization;

/**
 * @property int $id
 * @property string $uuid
 * @property int $organization_id
 * @property string $disk
 * @property string $path
 * @property string $original_name
 * @property string $mime_type
 * @property int $size_bytes
 * @property string $checksum_sha256
 * @property int|null $image_width
 * @property int|null $image_height
 * @property FileScanStatus $scan_status
 * @property FilePurpose $purpose
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class StoredFile extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<StoredFileFactory> */
    use HasFactory;

    use HasPublicUlid;

    protected $table = 'stored_files';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'uuid',
        'disk',
        'path',
        'original_name',
        'mime_type',
        'size_bytes',
        'checksum_sha256',
        'image_width',
        'image_height',
        'scan_status',
        'purpose',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'organization_id' => 'integer',
            'size_bytes' => 'integer',
            'image_width' => 'integer',
            'image_height' => 'integer',
            'scan_status' => FileScanStatus::class,
            'purpose' => FilePurpose::class,
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    /**
     * @return HasMany<FileAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(FileAttachment::class, 'stored_file_id');
    }

    public function isImage(): bool
    {
        return in_array($this->mime_type, ['image/jpeg', 'image/png', 'image/webp'], true);
    }
}
