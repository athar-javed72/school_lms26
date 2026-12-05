<?php

declare(strict_types=1);

namespace Modules\Platform\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Core\Casts\MoneyCast;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string|null $description
 * @property string $currency
 * @property int|null $max_active_students
 * @property int|null $max_branches
 * @property int|null $storage_gb
 * @property int|null $sms_credits_monthly
 * @property bool $is_public
 * @property bool $is_active
 */
final class Plan extends Model
{
    protected $table = 'plans';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'name',
        'description',
        'display_price',
        'currency',
        'max_active_students',
        'max_branches',
        'storage_gb',
        'sms_credits_monthly',
        'is_public',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'display_price' => MoneyCast::class,
            'max_active_students' => 'integer',
            'max_branches' => 'integer',
            'storage_gb' => 'integer',
            'sms_credits_monthly' => 'integer',
            'is_public' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<PlanModule, $this>
     */
    public function modules(): HasMany
    {
        return $this->hasMany(PlanModule::class, 'plan_id');
    }
}
