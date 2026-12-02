<?php

declare(strict_types=1);

namespace Modules\Identity\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Database\Factories\RolePermissionFactory;
use Modules\Identity\Models\Scopes\NullableOrganizationScope;

/**
 * @property int $id
 * @property int|null $organization_id
 * @property int $role_id
 * @property int $permission_id
 * @property VisibilityLevel|null $visibility
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class RolePermission extends Model
{
    /** @use HasFactory<RolePermissionFactory> */
    use HasFactory;

    protected $table = 'role_permissions';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'role_id',
        'permission_id',
        'visibility',
    ];

    protected static function booted(): void
    {
        self::addGlobalScope(new NullableOrganizationScope);

        self::creating(static function (self $rolePermission): void {
            $context = Tenancy::current();

            if (! Tenancy::isBypassed() && $context->hasOrganization()) {
                $rolePermission->setAttribute('organization_id', $context->requireOrganization());
            }
        });

        self::updating(static function (self $rolePermission): void {
            if ($rolePermission->isDirty('organization_id')) {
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
            'role_id' => 'integer',
            'permission_id' => 'integer',
            'visibility' => VisibilityLevel::class,
        ];
    }

    /**
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    /**
     * @return BelongsTo<Permission, $this>
     */
    public function permission(): BelongsTo
    {
        return $this->belongsTo(Permission::class, 'permission_id');
    }
}
