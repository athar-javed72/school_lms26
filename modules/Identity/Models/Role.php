<?php

declare(strict_types=1);

namespace Modules\Identity\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Core\Concerns\HasPublicUlid;
use Modules\Core\Enums\Portal;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Database\Factories\RoleFactory;
use Modules\Identity\Models\Scopes\NullableOrganizationScope;
use Modules\Organization\Models\Organization;

/**
 * @property int $id
 * @property string $uuid
 * @property int|null $organization_id
 * @property int $organization_key
 * @property string $slug
 * @property string $name
 * @property string|null $name_ur
 * @property Portal $portal
 * @property string|null $template_slug
 * @property int|null $template_version
 * @property bool $is_customized
 * @property bool $is_locked
 * @property VisibilityLevel $default_visibility
 * @property bool $requires_two_factor
 * @property string|null $description
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class Role extends Model
{
    /** @use HasFactory<RoleFactory> */
    use HasFactory;

    use HasPublicUlid;

    protected $table = 'roles';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'slug',
        'name',
        'name_ur',
        'portal',
        'template_slug',
        'template_version',
        'is_customized',
        'is_locked',
        'default_visibility',
        'requires_two_factor',
        'description',
    ];

    protected static function booted(): void
    {
        self::addGlobalScope(new NullableOrganizationScope);

        self::creating(static function (self $role): void {
            $context = Tenancy::current();

            if (! Tenancy::isBypassed() && $context->hasOrganization()) {
                $role->setAttribute('organization_id', $context->requireOrganization());
            }
        });

        self::updating(static function (self $role): void {
            if ($role->isDirty('organization_id')) {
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
            'portal' => Portal::class,
            'template_version' => 'integer',
            'is_customized' => 'boolean',
            'is_locked' => 'boolean',
            'default_visibility' => VisibilityLevel::class,
            'requires_two_factor' => 'boolean',
        ];
    }

    public function localizedName(): string
    {
        if (app()->getLocale() === 'ur' && is_string($this->name_ur) && $this->name_ur !== '') {
            return $this->name_ur;
        }

        return $this->name;
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    /**
     * @return HasMany<RolePermission, $this>
     */
    public function rolePermissions(): HasMany
    {
        return $this->hasMany(RolePermission::class, 'role_id');
    }

    /**
     * @return HasMany<UserRoleAssignment, $this>
     */
    public function userAssignments(): HasMany
    {
        return $this->hasMany(UserRoleAssignment::class, 'role_id');
    }

    /**
     * @return HasMany<IdentityPermissionSuggestion, $this>
     */
    public function permissionSuggestions(): HasMany
    {
        return $this->hasMany(IdentityPermissionSuggestion::class, 'role_id');
    }
}
