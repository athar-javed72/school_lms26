<?php

declare(strict_types=1);

namespace Modules\ImportExport\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\Tenancy\BelongsToOrganization;
use Modules\ImportExport\Database\Factories\ImportJobRowFactory;
use Modules\ImportExport\Enums\ImportJobRowStatus;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $import_job_id
 * @property int $row_number
 * @property ImportJobRowStatus $status
 * @property array<string, mixed> $data
 * @property array<string, mixed>|null $messages
 * @property string|null $created_record_type
 * @property int|null $created_record_id
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class ImportJobRow extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<ImportJobRowFactory> */
    use HasFactory;

    protected $table = 'import_job_rows';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'import_job_id',
        'row_number',
        'status',
        'data',
        'messages',
        'created_record_type',
        'created_record_id',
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
            'import_job_id' => 'integer',
            'row_number' => 'integer',
            'status' => ImportJobRowStatus::class,
            'data' => 'array',
            'messages' => 'array',
            'created_record_id' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ImportJob, $this>
     */
    public function importJob(): BelongsTo
    {
        return $this->belongsTo(ImportJob::class, 'import_job_id');
    }
}
