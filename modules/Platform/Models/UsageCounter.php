<?php

declare(strict_types=1);

namespace Modules\Platform\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Organization\Models\Organization;
use Modules\Platform\Database\Factories\UsageCounterFactory;

/**
 * @property int $id
 * @property int $organization_id
 * @property CarbonImmutable $counter_date
 * @property string $metric
 * @property int $value
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class UsageCounter extends Model
{
    /** @use HasFactory<UsageCounterFactory> */
    use HasFactory;

    protected $table = 'usage_counters';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'organization_id',
        'counter_date',
        'metric',
        'value',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'organization_id' => 'integer',
            'counter_date' => 'immutable_date',
            'value' => 'integer',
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
