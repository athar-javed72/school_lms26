<?php

declare(strict_types=1);

namespace Modules\Academic\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Academic\Database\Factories\StudyGroupSubjectFactory;
use Modules\Academic\Enums\SubjectRequirement;
use Modules\Academic\Enums\TargetQualification;
use Modules\Core\Concerns\Auditable;
use Modules\Core\Concerns\HasVisibilityScope;
use Modules\Core\Tenancy\BelongsToOrganization;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $study_group_id
 * @property int $education_level_id
 * @property int $subject_id
 * @property SubjectRequirement $requirement
 * @property string|null $alternative_set
 * @property string|null $elective_bucket
 * @property int $default_periods_per_week
 * @property list<array{code: string, name: string, max: int}>|null $default_components
 * @property TargetQualification|null $default_qualification
 * @property int $sort_order
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class StudyGroupSubject extends Model
{
    use Auditable;
    use BelongsToOrganization;

    /** @use HasFactory<StudyGroupSubjectFactory> */
    use HasFactory;

    use HasVisibilityScope;

    protected $table = 'study_group_subjects';

    protected string $auditModule = 'academic';

    protected string $auditResource = 'study_group_subject';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'study_group_id',
        'education_level_id',
        'subject_id',
        'requirement',
        'alternative_set',
        'elective_bucket',
        'default_periods_per_week',
        'default_components',
        'default_qualification',
        'sort_order',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'organization_id' => 'integer',
            'study_group_id' => 'integer',
            'education_level_id' => 'integer',
            'subject_id' => 'integer',
            'requirement' => SubjectRequirement::class,
            'default_periods_per_week' => 'integer',
            'default_components' => 'array',
            'default_qualification' => TargetQualification::class,
            'sort_order' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<StudyGroup, $this>
     */
    public function studyGroup(): BelongsTo
    {
        return $this->belongsTo(StudyGroup::class, 'study_group_id');
    }

    /**
     * @return BelongsTo<EducationLevel, $this>
     */
    public function educationLevel(): BelongsTo
    {
        return $this->belongsTo(EducationLevel::class, 'education_level_id');
    }

    /**
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }
}
