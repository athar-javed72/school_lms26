<?php

declare(strict_types=1);

namespace Modules\Identity\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\Concerns\HasPublicUlid;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Core\Tenancy\BelongsToOrganization;
use Modules\Identity\Database\Factories\UserPermissionOverrideFactory;
use Modules\Identity\Enums\PermissionOverrideEffect;
use Modules\Organization\Models\Organization;

/**
 * @property int $id
 * @property string $uuid
 * @property int $organization_id
 * @property int $user_id
 * @property int $permission_id
 * @property PermissionOverrideEffect $effect
 * @property ScopeType $scope_type
 * @property int|null $scope_id
 * @property VisibilityLevel|null $visibility
 * @property string $reason
 * @property CarbonImmutable|null $expires_at
 * @property int $granted_by
 * @property CarbonImmutable|null $revoked_at
 * @property int|null $revoked_by
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class UserPermissionOverride extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<UserPermissionOverrideFactory> */
    use HasFactory;

    use HasPublicUlid;

    protected $table = 'user_permission_overrides';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'permission_id',
        'effect',
        'scope_type',
        'scope_id',
        'visibility',
        'reason',
        'expires_at',
        'granted_by',
        'revoked_at',
        'revoked_by',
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
            'user_id' => 'integer',
            'permission_id' => 'integer',
            'effect' => PermissionOverrideEffect::class,
            'scope_type' => ScopeType::class,
            'scope_id' => 'integer',
            'visibility' => VisibilityLevel::class,
            'expires_at' => 'immutable_datetime',
            'granted_by' => 'integer',
            'revoked_at' => 'immutable_datetime',
            'revoked_by' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    public function isActiveAt(CarbonImmutable $moment): bool
    {
        if ($this->revoked_at !== null) {
            return false;
        }

        return $this->expires_at === null || $this->expires_at->gt($moment);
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
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<Permission, $this>
     */
    public function permission(): BelongsTo
    {
        return $this->belongsTo(Permission::class, 'permission_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function grantedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by');
    }
}
