<?php

declare(strict_types=1);

namespace Modules\Core\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Core\Database\Factories\FileAttachmentFactory;
use Modules\Core\Tenancy\BelongsToOrganization;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $stored_file_id
 * @property string $attachable_type
 * @property int $attachable_id
 * @property string $collection
 * @property int $sort_order
 * @property string|null $caption
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class FileAttachment extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<FileAttachmentFactory> */
    use HasFactory;

    protected $table = 'file_attachments';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'stored_file_id',
        'attachable_type',
        'attachable_id',
        'collection',
        'sort_order',
        'caption',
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
            'stored_file_id' => 'integer',
            'attachable_id' => 'integer',
            'sort_order' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<StoredFile, $this>
     */
    public function storedFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'stored_file_id');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }
}
