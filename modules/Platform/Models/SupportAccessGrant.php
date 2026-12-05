<?php

declare(strict_types=1);

namespace Modules\Platform\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\Concerns\HasPublicUlid;
use Modules\Identity\Models\User;
use Modules\Organization\Models\Organization;
use Modules\Platform\Enums\SupportAccessStatus;

/**
 * @property int $id
 * @property string $uuid
 * @property int $organization_id
 * @property int $requested_by
 * @property int $target_user_id
 * @property int|null $granted_by
 * @property SupportAccessStatus $status
 * @property string $reason
 * @property CarbonImmutable|null $requested_at
 * @property CarbonImmutable|null $granted_at
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $revoked_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class SupportAccessGrant extends Model
{
    use HasPublicUlid;

    protected $table = 'support_access_grants';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'uuid',
        'organization_id',
        'requested_by',
        'target_user_id',
        'granted_by',
        'status',
        'reason',
        'requested_at',
        'granted_at',
        'expires_at',
        'revoked_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'organization_id' => 'integer',
            'requested_by' => 'integer',
            'target_user_id' => 'integer',
            'granted_by' => 'integer',
            'status' => SupportAccessStatus::class,
            'requested_at' => 'immutable_datetime',
            'granted_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }

    public function isActive(): bool
    {
        if ($this->status !== SupportAccessStatus::Granted) {
            return false;
        }

        return $this->expires_at === null || $this->expires_at->isFuture();
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function targetUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }
}
