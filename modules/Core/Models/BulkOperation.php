<?php

declare(strict_types=1);

namespace Modules\Core\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\Concerns\HasPublicUlid;
use Modules\Core\Database\Factories\BulkOperationFactory;
use Modules\Core\Enums\BulkOperationStatus;
use Modules\Core\Tenancy\BelongsToOrganization;

/**
 * @property int $id
 * @property string $uuid
 * @property int $organization_id
 * @property string $operation_type
 * @property int $user_id
 * @property int|null $branch_id
 * @property array<string, mixed> $parameters
 * @property string|null $job_batch_id
 * @property BulkOperationStatus $status
 * @property int $total_items
 * @property int $processed_items
 * @property int $failed_items
 * @property int|null $result_file_id
 * @property array<string, mixed>|null $summary
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $finished_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class BulkOperation extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<BulkOperationFactory> */
    use HasFactory;

    use HasPublicUlid;

    protected $table = 'bulk_operations';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'operation_type',
        'user_id',
        'branch_id',
        'parameters',
        'job_batch_id',
        'status',
        'total_items',
        'processed_items',
        'failed_items',
        'result_file_id',
        'summary',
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
            'parameters' => 'array',
            'status' => BulkOperationStatus::class,
            'total_items' => 'integer',
            'processed_items' => 'integer',
            'failed_items' => 'integer',
            'result_file_id' => 'integer',
            'summary' => 'array',
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<StoredFile, $this>
     */
    public function resultFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'result_file_id');
    }
}
