<?php

declare(strict_types=1);

namespace Modules\ImportExport\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Core\Concerns\HasPublicUlid;
use Modules\Core\Models\BulkOperation;
use Modules\Core\Models\StoredFile;
use Modules\Core\Tenancy\BelongsToOrganization;
use Modules\Identity\Models\User;
use Modules\ImportExport\Database\Factories\ImportJobFactory;
use Modules\ImportExport\Enums\ImportJobStatus;
use Modules\Organization\Models\Branch;

/**
 * @property int $id
 * @property string $uuid
 * @property int $organization_id
 * @property string $import_type
 * @property int $user_id
 * @property int|null $branch_id
 * @property int $stored_file_id
 * @property int|null $import_mapping_id
 * @property array<string, string|null> $column_mapping
 * @property array<string, mixed> $options
 * @property ImportJobStatus $status
 * @property int $total_rows
 * @property int $valid_rows
 * @property int $warning_rows
 * @property int $error_rows
 * @property int $imported_rows
 * @property int|null $error_file_id
 * @property int|null $bulk_operation_id
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $finished_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class ImportJob extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<ImportJobFactory> */
    use HasFactory;

    use HasPublicUlid;

    protected $table = 'import_jobs';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'import_type',
        'user_id',
        'branch_id',
        'stored_file_id',
        'import_mapping_id',
        'column_mapping',
        'options',
        'status',
        'total_rows',
        'valid_rows',
        'warning_rows',
        'error_rows',
        'imported_rows',
        'error_file_id',
        'bulk_operation_id',
        'started_at',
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
            'stored_file_id' => 'integer',
            'import_mapping_id' => 'integer',
            'column_mapping' => 'array',
            'options' => 'array',
            'status' => ImportJobStatus::class,
            'total_rows' => 'integer',
            'valid_rows' => 'integer',
            'warning_rows' => 'integer',
            'error_rows' => 'integer',
            'imported_rows' => 'integer',
            'error_file_id' => 'integer',
            'bulk_operation_id' => 'integer',
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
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

    /**
     * @return BelongsTo<StoredFile, $this>
     */
    public function errorFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'error_file_id');
    }

    /**
     * @return BelongsTo<ImportMapping, $this>
     */
    public function mapping(): BelongsTo
    {
        return $this->belongsTo(ImportMapping::class, 'import_mapping_id');
    }

    /**
     * @return BelongsTo<BulkOperation, $this>
     */
    public function bulkOperation(): BelongsTo
    {
        return $this->belongsTo(BulkOperation::class, 'bulk_operation_id');
    }

    /**
     * @return HasMany<ImportJobRow, $this>
     */
    public function rows(): HasMany
    {
        return $this->hasMany(ImportJobRow::class, 'import_job_id');
    }
}
