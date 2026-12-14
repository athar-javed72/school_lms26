<?php

declare(strict_types=1);

namespace Modules\Approval\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Approval\Database\Factories\ApprovalDelegationFactory;
use Modules\Core\Concerns\HasPublicUlid;
use Modules\Core\Tenancy\BelongsToOrganization;
use Modules\Identity\Models\User;

/**
 * @property int $id
 * @property string $uuid
 * @property int $organization_id
 * @property int $delegator_user_id
 * @property int $delegate_user_id
 * @property list<string>|null $request_types
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property string $reason
 * @property CarbonImmutable|null $revoked_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $delegator
 * @property-read User|null $delegate
 */
final class ApprovalDelegation extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<ApprovalDelegationFactory> */
    use HasFactory;

    use HasPublicUlid;

    protected $table = 'approval_delegations';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'delegator_user_id',
        'delegate_user_id',
        'request_types',
        'starts_on',
        'ends_on',
        'reason',
        'revoked_at',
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
            'delegator_user_id' => 'integer',
            'delegate_user_id' => 'integer',
            'request_types' => 'array',
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'revoked_at' => 'immutable_datetime',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function delegator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delegator_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function delegate(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delegate_user_id');
    }

    public function isActiveOn(CarbonImmutable $date): bool
    {
        if ($this->revoked_at !== null) {
            return false;
        }

        return $this->starts_on->lessThanOrEqualTo($date)
            && $this->ends_on->greaterThanOrEqualTo($date);
    }

    public function coversType(string $requestType): bool
    {
        if ($this->request_types === null || $this->request_types === []) {
            return true;
        }

        return in_array($requestType, $this->request_types, true);
    }

    protected static function newFactory(): ApprovalDelegationFactory
    {
        return ApprovalDelegationFactory::new();
    }
}
