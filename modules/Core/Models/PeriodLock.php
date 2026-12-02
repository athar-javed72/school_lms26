<?php

declare(strict_types=1);

namespace Modules\Core\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Concerns\HasPublicUlid;
use Modules\Core\Database\Factories\PeriodLockFactory;
use Modules\Core\Enums\PeriodLockModule;
use Modules\Core\Enums\PeriodLockStatus;
use Modules\Core\Tenancy\BelongsToOrganization;

/**
 * @property int $id
 * @property string $uuid
 * @property int $organization_id
 * @property int|null $branch_id
 * @property int $branch_key
 * @property PeriodLockModule $module
 * @property CarbonImmutable $period_start
 * @property CarbonImmutable $period_end
 * @property PeriodLockStatus $status
 * @property CarbonImmutable $locked_at
 * @property int $locked_by
 * @property CarbonImmutable|null $unlocked_at
 * @property int|null $unlocked_by
 * @property int|null $unlock_request_id
 * @property CarbonImmutable|null $relock_due_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class PeriodLock extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<PeriodLockFactory> */
    use HasFactory;

    use HasPublicUlid;

    protected $table = 'period_locks';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'module',
        'period_start',
        'period_end',
        'status',
        'locked_at',
        'locked_by',
        'unlocked_at',
        'unlocked_by',
        'unlock_request_id',
        'relock_due_at',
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
            'branch_id' => 'integer',
            'branch_key' => 'integer',
            'module' => PeriodLockModule::class,
            'period_start' => 'immutable_date',
            'period_end' => 'immutable_date',
            'status' => PeriodLockStatus::class,
            'locked_at' => 'immutable_datetime',
            'locked_by' => 'integer',
            'unlocked_at' => 'immutable_datetime',
            'unlocked_by' => 'integer',
            'unlock_request_id' => 'integer',
            'relock_due_at' => 'immutable_datetime',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }
}
