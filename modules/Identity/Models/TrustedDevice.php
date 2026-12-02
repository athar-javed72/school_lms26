<?php

declare(strict_types=1);

namespace Modules\Identity\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\Concerns\HasPublicUlid;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Database\Factories\TrustedDeviceFactory;
use Modules\Identity\Models\Scopes\NullableOrganizationScope;
use Modules\Organization\Models\Organization;

/**
 * @property int $id
 * @property string $uuid
 * @property int|null $organization_id
 * @property int $user_id
 * @property string $device_name
 * @property string $fingerprint_hash
 * @property string|null $platform
 * @property CarbonImmutable $registered_at
 * @property CarbonImmutable|null $last_used_at
 * @property CarbonImmutable|null $revoked_at
 * @property int|null $revoked_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class TrustedDevice extends Model
{
    /** @use HasFactory<TrustedDeviceFactory> */
    use HasFactory;

    use HasPublicUlid;

    protected $table = 'trusted_devices';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'device_name',
        'fingerprint_hash',
        'platform',
        'registered_at',
        'last_used_at',
        'revoked_at',
        'revoked_by',
    ];

    protected static function booted(): void
    {
        self::addGlobalScope(new NullableOrganizationScope);

        self::creating(static function (self $device): void {
            if (Tenancy::isBypassed()) {
                return;
            }

            $context = Tenancy::current();
            if ($context->hasOrganization()) {
                $device->setAttribute('organization_id', $context->requireOrganization());
            }
        });

        self::updating(static function (self $device): void {
            if ($device->isDirty('organization_id') && $device->getOriginal('organization_id') !== null) {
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
            'user_id' => 'integer',
            'revoked_by' => 'integer',
            'registered_at' => 'immutable_datetime',
            'last_used_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }

    protected static function newFactory(): TrustedDeviceFactory
    {
        return TrustedDeviceFactory::new();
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

    public function isActive(): bool
    {
        return $this->revoked_at === null;
    }
}
