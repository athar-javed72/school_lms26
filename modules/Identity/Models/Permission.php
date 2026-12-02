<?php

declare(strict_types=1);

namespace Modules\Identity\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Core\Enums\Portal;

/**
 * @property int $id
 * @property string $key
 * @property string $module
 * @property string $resource
 * @property string $action
 * @property string $label_en
 * @property string|null $label_ur
 * @property bool $is_sensitive
 * @property bool $org_scope_only
 * @property list<string> $allowed_scope_types
 * @property Portal $portal
 * @property string $release
 * @property array<string, string|null> $default_template_roles
 * @property bool $is_deprecated
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class Permission extends Model
{
    protected $table = 'permissions';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'key',
        'module',
        'resource',
        'action',
        'label_en',
        'label_ur',
        'is_sensitive',
        'org_scope_only',
        'allowed_scope_types',
        'portal',
        'release',
        'default_template_roles',
        'is_deprecated',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_sensitive' => 'boolean',
            'org_scope_only' => 'boolean',
            'allowed_scope_types' => 'array',
            'portal' => Portal::class,
            'default_template_roles' => 'array',
            'is_deprecated' => 'boolean',
        ];
    }

    public function localizedLabel(): string
    {
        if (app()->getLocale() === 'ur' && is_string($this->label_ur) && $this->label_ur !== '') {
            return $this->label_ur;
        }

        return $this->label_en;
    }

    /**
     * @return HasMany<RolePermission, $this>
     */
    public function rolePermissions(): HasMany
    {
        return $this->hasMany(RolePermission::class, 'permission_id');
    }
}
