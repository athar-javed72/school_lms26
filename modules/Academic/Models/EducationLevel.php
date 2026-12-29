<?php

declare(strict_types=1);

namespace Modules\Academic\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Academic\Database\Factories\EducationLevelFactory;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Enums\EducationStage;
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
 * @property int $display_order
 * @property EducationStage $stage
 * @property AcademicTrack $track
 * @property int|null $grade_equivalent
 * @property bool $is_external_exam_level
 * @property bool $has_board_assessment
 * @property bool $student_login_default
 * @property bool $is_active
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 * @property int|null $deleted_by
 */
final class EducationLevel extends Model
{
    use Auditable;
    use BelongsToOrganization;

    /** @use HasFactory<EducationLevelFactory> */
    use HasFactory;

    use HasPublicUlid;
    use HasVisibilityScope;
    use SoftDeletes;

    protected $table = 'education_levels';

    protected string $auditModule = 'academic';

    protected string $auditResource = 'education_level';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'institution_id',
        'code',
        'name',
        'name_ur',
        'display_order',
        'stage',
        'track',
        'grade_equivalent',
        'is_external_exam_level',
        'has_board_assessment',
        'student_login_default',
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
            'display_order' => 'integer',
            'stage' => EducationStage::class,
            'track' => AcademicTrack::class,
            'grade_equivalent' => 'integer',
            'is_external_exam_level' => 'boolean',
            'has_board_assessment' => 'boolean',
            'student_login_default' => 'boolean',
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
     * @return BelongsTo<Institution, $this>
     */
    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class, 'institution_id');
    }

    /**
     * @return HasMany<EducationLevelProgression, $this>
     */
    public function outgoingProgressions(): HasMany
    {
        return $this->hasMany(EducationLevelProgression::class, 'from_level_id');
    }

    /**
     * @return HasMany<EducationLevelProgression, $this>
     */
    public function incomingProgressions(): HasMany
    {
        return $this->hasMany(EducationLevelProgression::class, 'to_level_id');
    }
}
