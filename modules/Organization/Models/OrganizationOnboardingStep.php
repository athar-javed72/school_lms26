<?php

declare(strict_types=1);

namespace Modules\Organization\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Tenancy\BelongsToOrganization;
use Modules\Organization\Database\Factories\OrganizationOnboardingStepFactory;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $step_key
 * @property CarbonImmutable $completed_at
 * @property int $completed_by
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class OrganizationOnboardingStep extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<OrganizationOnboardingStepFactory> */
    use HasFactory;

    protected $table = 'organization_onboarding_steps';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'step_key',
        'completed_at',
        'completed_by',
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
            'completed_at' => 'immutable_datetime',
            'completed_by' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }
}
