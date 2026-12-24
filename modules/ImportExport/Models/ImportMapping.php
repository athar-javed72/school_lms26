<?php

declare(strict_types=1);

namespace Modules\ImportExport\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Core\Concerns\HasPublicUlid;
use Modules\Core\Tenancy\BelongsToOrganization;
use Modules\ImportExport\Database\Factories\ImportMappingFactory;

/**
 * @property int $id
 * @property string $uuid
 * @property int $organization_id
 * @property string $import_type
 * @property string $name
 * @property array<string, string|null> $mapping
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class ImportMapping extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<ImportMappingFactory> */
    use HasFactory;

    use HasPublicUlid;

    protected $table = 'import_mappings';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'import_type',
        'name',
        'mapping',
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
            'mapping' => 'array',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    /**
     * @return HasMany<ImportJob, $this>
     */
    public function importJobs(): HasMany
    {
        return $this->hasMany(ImportJob::class, 'import_mapping_id');
    }
}
