<?php

declare(strict_types=1);

namespace Modules\Identity\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Modules\Core\Concerns\Auditable;
use Modules\Core\Concerns\HasPublicUlid;
use Modules\Core\Concerns\HasVisibilityScope;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Database\Factories\UserFactory;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\Scopes\UserScope;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Organization;

/**
 * @property int $id
 * @property string $uuid
 * @property int|null $organization_id
 * @property int $organization_key
 * @property string $name
 * @property string|null $name_ur
 * @property string|null $email
 * @property string|null $mobile_e164
 * @property string|null $username
 * @property string $password
 * @property string $locale
 * @property UserStatus $status
 * @property bool $must_change_password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property CarbonImmutable|null $two_factor_confirmed_at
 * @property CarbonImmutable|null $email_verified_at
 * @property CarbonImmutable|null $mobile_verified_at
 * @property int $failed_login_count
 * @property CarbonImmutable|null $locked_until
 * @property CarbonImmutable|null $password_changed_at
 * @property CarbonImmutable|null $last_login_at
 * @property string|null $last_login_ip
 * @property int|null $preferred_branch_id
 * @property string|null $preferred_portal
 * @property array<string, mixed>|null $preferences
 * @property string|null $remember_token
 * @property CarbonImmutable|null $deactivated_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class User extends Authenticatable
{
    use Auditable;

    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasPublicUlid;
    use HasVisibilityScope;
    use TwoFactorAuthenticatable;

    protected $table = 'users';

    protected string $auditModule = 'identity';

    protected string $auditResource = 'user';

    /**
     * @var list<string>
     */
    protected array $auditExcluded = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'name_ur',
        'email',
        'mobile_e164',
        'username',
        'password',
        'locale',
        'status',
        'must_change_password',
        'preferred_branch_id',
        'preferred_portal',
        'preferences',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    protected static function booted(): void
    {
        self::addGlobalScope(new UserScope);

        self::creating(static function (self $user): void {
            $context = Tenancy::current();

            if (! Tenancy::isBypassed() && $context->hasOrganization()) {
                $user->setAttribute('organization_id', $context->requireOrganization());
            }
        });

        self::updating(static function (self $user): void {
            if ($user->isDirty('organization_id')) {
                throw new DomainRuleViolation(
                    errorCode: 'core.organization_immutable',
                    translationKey: 'core::errors.organization_immutable',
                );
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'organization_id' => 'integer',
            'organization_key' => 'integer',
            'preferred_branch_id' => 'integer',
            'password' => 'hashed',
            'status' => UserStatus::class,
            'must_change_password' => 'boolean',
            'failed_login_count' => 'integer',
            'two_factor_confirmed_at' => 'immutable_datetime',
            'email_verified_at' => 'immutable_datetime',
            'mobile_verified_at' => 'immutable_datetime',
            'locked_until' => 'immutable_datetime',
            'password_changed_at' => 'immutable_datetime',
            'last_login_at' => 'immutable_datetime',
            'deactivated_at' => 'immutable_datetime',
            'preferences' => 'array',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function preferenceBag(): array
    {
        $raw = $this->attributes['preferences'] ?? null;
        if (is_array($raw)) {
            return $raw;
        }
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);

            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }

    public function isPlatformUser(): bool
    {
        return $this->organization_id === null;
    }

    /**
     * Safe under Model::shouldBeStrict() when factory-built models lack unloaded columns.
     */
    public function hasEnabledTwoFactorAuthentication(): bool
    {
        $secret = $this->attributes['two_factor_secret'] ?? null;
        $confirmedAt = $this->attributes['two_factor_confirmed_at'] ?? null;

        if (Fortify::confirmsTwoFactorAuthentication()) {
            return $secret !== null && $confirmedAt !== null;
        }

        return $secret !== null;
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function preferredBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'preferred_branch_id');
    }

    /**
     * @return HasMany<UserRoleAssignment, $this>
     */
    public function roleAssignments(): HasMany
    {
        return $this->hasMany(UserRoleAssignment::class, 'user_id');
    }

    /**
     * @return HasMany<UserPermissionOverride, $this>
     */
    public function permissionOverrides(): HasMany
    {
        return $this->hasMany(UserPermissionOverride::class, 'user_id');
    }

    /**
     * @return HasMany<PlatformUserRole, $this>
     */
    public function platformRoles(): HasMany
    {
        return $this->hasMany(PlatformUserRole::class, 'user_id');
    }
}
