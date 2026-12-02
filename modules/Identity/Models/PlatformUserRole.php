<?php

declare(strict_types=1);

namespace Modules\Identity\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property int $role_id
 * @property int $assigned_by
 * @property string|null $reason
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $revoked_at
 */
final class PlatformUserRole extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'platform_user_roles';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'role_id',
        'assigned_by',
        'reason',
        'created_at',
        'revoked_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'role_id' => 'integer',
            'assigned_by' => 'integer',
            'created_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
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
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }
}
