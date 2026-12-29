<?php

declare(strict_types=1);

namespace Modules\Academic\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Academic\Database\Factories\AcademicClassFactory;
use Modules\Core\Concerns\Auditable;
use Modules\Core\Concerns\HasPublicUlid;
use Modules\Core\Concerns\HasVisibilityScope;
use Modules\Core\Tenancy\BelongsToBranch;
use Modules\Core\Tenancy\BelongsToOrganization;
use Modules\Organization\Models\Branch;

/**
 * @property int $id
 * @property string $uuid
 * @property int $organization_id
 * @property int $branch_id
 * @property int $academic_session_id
 * @property int $education_level_id
 * @property int $study_group_id
 * @property string $name
 * @property string $name_ur
 * @property int $display_order
 * @property bool $is_active
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 * @property int|null $deleted_by
 */
final class AcademicClass extends Model
{
    use Auditable;
    use BelongsToBranch;
    use BelongsToOrganization;

    /** @use HasFactory<AcademicClassFactory> */
    use HasFactory;

    use HasPublicUlid;
    use HasVisibilityScope;
    use SoftDeletes;

    protected $table = 'academic_classes';

    protected string $auditModule = 'academic';

    protected string $auditResource = 'class';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'academic_session_id',
        'education_level_id',
        'study_group_id',
        'name',
        'name_ur',
        'display_order',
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
            'branch_id' => 'integer',
            'academic_session_id' => 'integer',
            'education_level_id' => 'integer',
            'study_group_id' => 'integer',
            'display_order' => 'integer',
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

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id')->withTrashed();
    }

    /**
     * @return BelongsTo<AcademicSession, $this>
     */
    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class, 'academic_session_id');
    }

    /**
     * @return BelongsTo<EducationLevel, $this>
     */
    public function educationLevel(): BelongsTo
    {
        return $this->belongsTo(EducationLevel::class, 'education_level_id')->withTrashed();
    }

    /**
     * Preserves study group name on historical/closed sessions even if the group is soft-deleted (Owner Decision H).
     *
     * @return BelongsTo<StudyGroup, $this>
     */
    public function studyGroup(): BelongsTo
    {
        return $this->belongsTo(StudyGroup::class, 'study_group_id')->withTrashed();
    }

    /**
     * @return HasMany<Section, $this>
     */
    public function sections(): HasMany
    {
        return $this->hasMany(Section::class, 'academic_class_id');
    }

    /**
     * @return HasMany<ClassSubject, $this>
     */
    public function classSubjects(): HasMany
    {
        return $this->hasMany(ClassSubject::class, 'academic_class_id');
    }

    /**
     * @return HasMany<TeachingGroup, $this>
     */
    public function teachingGroups(): HasMany
    {
        return $this->hasMany(TeachingGroup::class, 'academic_class_id');
    }
}
