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
use Modules\Core\Tenancy\BelongsToOrganization;
use Modules\Organization\Database\Factories\InstitutionFactory;
use Modules\Organization\Enums\InstitutionCurriculum;
use Modules\Organization\Enums\InstitutionType;

/**
 * @property int $id
 * @property string $uuid
 * @property int $organization_id
 * @property string $name
 * @property string|null $name_ur
 * @property string|null $short_name
 * @property InstitutionType $type
 * @property InstitutionCurriculum $curriculum
 * @property string|null $registration_no
 * @property int|null $logo_file_id
 * @property string|null $address
 * @property string|null $phone
 * @property string|null $email
 * @property bool $is_active
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 * @property int|null $deleted_by
 */
final class Institution extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<InstitutionFactory> */
    use HasFactory;

    use HasPublicUlid;
    use SoftDeletes;

    protected $table = 'institutions';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'name_ur',
        'short_name',
        'type',
        'curriculum',
        'registration_no',
        'logo_file_id',
        'address',
        'phone',
        'email',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'organization_id' => 'integer',
            'logo_file_id' => 'integer',
            'type' => InstitutionType::class,
            'curriculum' => InstitutionCurriculum::class,
            'is_active' => 'boolean',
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
     * @return HasMany<Branch, $this>
     */
    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class, 'institution_id');
    }
}
