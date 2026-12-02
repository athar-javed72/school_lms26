<?php

declare(strict_types=1);

namespace Modules\Organization\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Core\Concerns\HasPublicUlid;
use Modules\Core\Contracts\Tenancy\TenantResolver;
use Modules\Organization\Database\Factories\OrganizationFactory;
use Modules\Organization\Enums\OrganizationStatus;

/**
 * @property int $id
 * @property string $uuid
 * @property string $slug
 * @property string $legal_name
 * @property string $display_name
 * @property string|null $display_name_ur
 * @property OrganizationStatus $status
 * @property string $timezone
 * @property string $currency
 * @property string $default_locale
 * @property int $fiscal_year_start_month
 * @property string|null $ntn
 * @property string|null $address
 * @property string|null $city
 * @property string|null $phone
 * @property string|null $email
 * @property int|null $logo_file_id
 * @property CarbonImmutable|null $trial_ends_at
 * @property CarbonImmutable|null $suspended_at
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class Organization extends Model
{
    /** @use HasFactory<OrganizationFactory> */
    use HasFactory;

    use HasPublicUlid;

    protected $table = 'organizations';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'slug',
        'legal_name',
        'display_name',
        'display_name_ur',
        'status',
        'timezone',
        'currency',
        'default_locale',
        'fiscal_year_start_month',
        'ntn',
        'address',
        'city',
        'phone',
        'email',
        'logo_file_id',
        'trial_ends_at',
        'suspended_at',
        'archived_at',
    ];

    protected static function booted(): void
    {
        $invalidate = static function (self $organization): void {
            if (app()->bound(TenantResolver::class)) {
                app(TenantResolver::class)->invalidateForOrganization((int) $organization->getKey());
            }
        };

        self::saved($invalidate);
        self::deleted($invalidate);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => OrganizationStatus::class,
            'fiscal_year_start_month' => 'integer',
            'logo_file_id' => 'integer',
            'trial_ends_at' => 'immutable_datetime',
            'suspended_at' => 'immutable_datetime',
            'archived_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<Institution, $this>
     */
    public function institutions(): HasMany
    {
        return $this->hasMany(Institution::class, 'organization_id');
    }

    /**
     * @return HasMany<Branch, $this>
     */
    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class, 'organization_id');
    }

    /**
     * @return HasMany<Department, $this>
     */
    public function departments(): HasMany
    {
        return $this->hasMany(Department::class, 'organization_id');
    }
}
