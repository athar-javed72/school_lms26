<?php

declare(strict_types=1);

namespace Modules\Organization\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Core\Concerns\HasPublicUlid;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\BelongsToOrganization;
use Modules\Organization\Database\Factories\BranchFactory;
use Modules\Organization\Enums\BranchStatus;

/**
 * @property int $id
 * @property string $uuid
 * @property int $organization_id
 * @property int $institution_id
 * @property string $code
 * @property string $name
 * @property string|null $name_ur
 * @property string|null $address
 * @property string|null $city
 * @property string|null $district
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $latitude
 * @property string|null $longitude
 * @property int|null $geofence_radius_m
 * @property list<string>|null $available_wings
 * @property CarbonImmutable|null $opened_on
 * @property BranchStatus $status
 * @property CarbonImmutable|null $deactivated_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 * @property int|null $deleted_by
 */
final class Branch extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<BranchFactory> */
    use HasFactory;

    use HasPublicUlid;
    use SoftDeletes;

    protected $table = 'branches';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'institution_id',
        'code',
        'name',
        'name_ur',
        'address',
        'city',
        'district',
        'phone',
        'email',
        'latitude',
        'longitude',
        'geofence_radius_m',
        'available_wings',
        'opened_on',
        'status',
        'deactivated_at',
    ];

    protected static function booted(): void
    {
        self::updating(static function (self $branch): void {
            if ($branch->isDirty('institution_id') && $branch->getOriginal('institution_id') !== null) {
                throw new DomainRuleViolation(
                    errorCode: 'organization.branch_institution_immutable',
                    translationKey: 'organization::errors.branch_institution_immutable',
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
            'institution_id' => 'integer',
            'geofence_radius_m' => 'integer',
            'available_wings' => 'array',
            'opened_on' => 'immutable_date',
            'status' => BranchStatus::class,
            'deactivated_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    /**
     * @return BelongsTo<Institution, $this>
     */
    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class, 'institution_id');
    }

    /**
     * @return HasMany<BranchBankAccount, $this>
     */
    public function bankAccounts(): HasMany
    {
        return $this->hasMany(BranchBankAccount::class, 'branch_id');
    }

    /**
     * @return HasMany<Department, $this>
     */
    public function departments(): HasMany
    {
        return $this->hasMany(Department::class, 'branch_id');
    }

    /**
     * @return HasMany<Shift, $this>
     */
    public function shifts(): HasMany
    {
        return $this->hasMany(Shift::class, 'branch_id');
    }

    /**
     * @return HasMany<Room, $this>
     */
    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class, 'branch_id');
    }
}
