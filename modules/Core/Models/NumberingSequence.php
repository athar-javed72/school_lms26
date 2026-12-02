<?php

declare(strict_types=1);

namespace Modules\Core\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Database\Factories\NumberingSequenceFactory;
use Modules\Core\Enums\NumberingResetPolicy;
use Modules\Core\Enums\NumberingScopeType;
use Modules\Core\Tenancy\BelongsToOrganization;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $sequence_key
 * @property NumberingScopeType $scope_type
 * @property int $scope_id
 * @property string $period_key
 * @property string $format
 * @property int $next_value
 * @property int $padding
 * @property bool $is_gapless
 * @property NumberingResetPolicy $reset_policy
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class NumberingSequence extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<NumberingSequenceFactory> */
    use HasFactory;

    protected $table = 'numbering_sequences';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'sequence_key',
        'scope_type',
        'scope_id',
        'period_key',
        'format',
        'next_value',
        'padding',
        'is_gapless',
        'reset_policy',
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
            'scope_type' => NumberingScopeType::class,
            'scope_id' => 'integer',
            'next_value' => 'integer',
            'padding' => 'integer',
            'is_gapless' => 'boolean',
            'reset_policy' => NumberingResetPolicy::class,
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }
}
