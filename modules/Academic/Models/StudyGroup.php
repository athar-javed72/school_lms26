<?php

declare(strict_types=1);

namespace Modules\Academic\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Academic\Database\Factories\StudyGroupFactory;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Core\Concerns\Auditable;
use Modules\Core\Concerns\HasPublicUlid;
use Modules\Core\Concerns\HasVisibilityScope;
use Modules\Core\Tenancy\BelongsToOrganization;
use Modules\Organization\Models\Institution;

/**
 * @property int $id
 * @property string $uuid
 * @property int $organization_id
 * @property int $institution_id
 * @property string $code
 * @property string $name
 * @property string $name_ur
 * @property string|null $short_name
 * @property string|null $short_name_ur
 * @property AcademicTrack $track
 * @property bool $is_system
 * @property bool $is_active
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 * @property int|null $deleted_by
 */
final class StudyGroup extends Model
{
    use Auditable;
    use BelongsToOrganization;

    /** @use HasFactory<StudyGroupFactory> */
    use HasFactory;

    use HasPublicUlid;
    use HasVisibilityScope;
    use SoftDeletes;

    protected $table = 'study_groups';

    protected string $auditModule = 'academic';

    protected string $auditResource = 'study_group';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'institution_id',
        'code',
        'name',
        'name_ur',
        'short_name',
        'short_name_ur',
        'track',
        'is_system',
        'is_active',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'organization_id' => 'integer',
            'institution_id' => 'integer',
            'track' => AcademicTrack::class,
            'is_system' => 'boolean',
            'is_active' => 'boolean',
            'created_by' => 'integer',
            'updated_by' => 'integer',
            'deleted_by' => 'integer',
            'deleted_at' => 'immutable_datetime',
        ];
    }

    public function displayName(?string $locale = null): string
    {
        $resolved = $locale ?? app()->getLocale();

        return $resolved === 'ur' && $this->name_ur !== '' ? $this->name_ur : $this->name;
    }

    public function shortDisplayName(?string $locale = null): string
    {
        $resolved = $locale ?? app()->getLocale();

        if ($resolved === 'ur') {
            if (is_string($this->short_name_ur) && trim($this->short_name_ur) !== '') {
                return $this->short_name_ur;
            }

            return $this->displayName('ur');
        }

        if (is_string($this->short_name) && trim($this->short_name) !== '') {
            return $this->short_name;
        }

        return $this->displayName('en');
    }

    /**
     * @return BelongsTo<Institution, $this>
     */
    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class, 'institution_id');
    }

    /**
     * @return HasMany<StudyGroupLevel, $this>
     */
    public function groupLevels(): HasMany
    {
        return $this->hasMany(StudyGroupLevel::class, 'study_group_id');
    }

    /**
     * @return HasMany<StudyGroupElectiveBucket, $this>
     */
    public function electiveBuckets(): HasMany
    {
        return $this->hasMany(StudyGroupElectiveBucket::class, 'study_group_id');
    }

    /**
     * @return HasMany<StudyGroupSubject, $this>
     */
    public function groupSubjects(): HasMany
    {
        return $this->hasMany(StudyGroupSubject::class, 'study_group_id');
    }
}
