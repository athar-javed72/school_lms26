<?php

declare(strict_types=1);

namespace Modules\ImportExport\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\Concerns\HasPublicUlid;
use Modules\Core\Models\StoredFile;
use Modules\Core\Tenancy\BelongsToOrganization;
use Modules\Identity\Models\User;
use Modules\ImportExport\Database\Factories\ExportJobFactory;
use Modules\ImportExport\Enums\ExportFormat;
use Modules\ImportExport\Enums\ExportJobStatus;
use Modules\Organization\Models\Branch;

/**
 * @property int $id
 * @property string $uuid
 * @property int $organization_id
 * @property string $export_type
 * @property int $user_id
 * @property int|null $branch_id
 * @property array<string, mixed> $filters
 * @property ExportFormat $format
 * @property ExportJobStatus $status
 * @property int|null $row_count
 * @property int|null $stored_file_id
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $finished_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class ExportJob extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<ExportJobFactory> */
    use HasFactory;

    use HasPublicUlid;

    protected $table = 'export_jobs';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'export_type',
        'user_id',
        'branch_id',
        'filters',
        'format',
        'status',
        'row_count',
        'stored_file_id',
        'expires_at',
        'finished_at',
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
            'user_id' => 'integer',
            'branch_id' => 'integer',
            'filters' => 'array',
            'format' => ExportFormat::class,
            'status' => ExportJobStatus::class,
            'row_count' => 'integer',
            'stored_file_id' => 'integer',
            'expires_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    public function isExpired(): bool
    {
        if ($this->status === ExportJobStatus::Expired) {
            return true;
        }

        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isDownloadable(): bool
    {
        return $this->status === ExportJobStatus::Completed
            && $this->stored_file_id !== null
            && ! $this->isExpired();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    /**
     * @return BelongsTo<StoredFile, $this>
     */
    public function storedFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'stored_file_id');
    }
}
