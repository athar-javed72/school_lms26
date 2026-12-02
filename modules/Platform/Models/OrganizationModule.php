<?php

declare(strict_types=1);

namespace Modules\Platform\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Organization\Models\Organization;
use Modules\Platform\Database\Factories\OrganizationModuleFactory;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $module_key
 * @property bool $is_enabled
 * @property CarbonImmutable|null $starts_on
 * @property CarbonImmutable|null $ends_on
 * @property array<string, mixed>|null $limit_overrides
 * @property string $reason
 * @property int|null $granted_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class OrganizationModule extends Model
{
    /** @use HasFactory<OrganizationModuleFactory> */
    use HasFactory;

    protected $table = 'organization_modules';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'organization_id',
        'module_key',
        'is_enabled',
        'starts_on',
        'ends_on',
        'limit_overrides',
        'reason',
        'granted_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'organization_id' => 'integer',
            'is_enabled' => 'boolean',
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'limit_overrides' => 'array',
            'granted_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }
}
