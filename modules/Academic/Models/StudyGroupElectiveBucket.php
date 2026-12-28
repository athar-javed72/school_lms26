<?php

declare(strict_types=1);

namespace Modules\Academic\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Academic\Database\Factories\StudyGroupElectiveBucketFactory;
use Modules\Core\Concerns\Auditable;
use Modules\Core\Concerns\HasVisibilityScope;
use Modules\Core\Tenancy\BelongsToOrganization;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $study_group_id
 * @property int $education_level_id
 * @property string $bucket_code
 * @property string $label
 * @property string|null $label_ur
 * @property int $min_choices
 * @property int $max_choices
 * @property string|null $timetable_block_label
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class StudyGroupElectiveBucket extends Model
{
    use Auditable;
    use BelongsToOrganization;

    /** @use HasFactory<StudyGroupElectiveBucketFactory> */
    use HasFactory;

    use HasVisibilityScope;

    protected $table = 'study_group_elective_buckets';

    protected string $auditModule = 'academic';

    protected string $auditResource = 'study_group_elective_bucket';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'study_group_id',
        'education_level_id',
        'bucket_code',
        'label',
        'label_ur',
        'min_choices',
        'max_choices',
        'timetable_block_label',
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
            'min_choices' => 'integer',
            'max_choices' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    public function displayLabel(?string $locale = null): string
    {
        $resolved = $locale ?? app()->getLocale();

        return $resolved === 'ur' && is_string($this->label_ur) && $this->label_ur !== ''
            ? $this->label_ur
            : $this->label;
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
}
