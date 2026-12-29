<?php

declare(strict_types=1);

namespace Modules\Academic\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Academic\Database\Factories\ClassSubjectFactory;
use Modules\Academic\Enums\SubjectRequirement;
use Modules\Academic\Enums\TargetQualification;
use Modules\Core\Concerns\Auditable;
use Modules\Core\Concerns\HasVisibilityScope;
use Modules\Core\Tenancy\BelongsToBranch;
use Modules\Core\Tenancy\BelongsToOrganization;
use Modules\Organization\Models\Branch;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $branch_id
 * @property int $academic_class_id
 * @property int $subject_id
 * @property SubjectRequirement $requirement
 * @property string|null $alternative_set
 * @property string|null $elective_bucket
 * @property int $periods_per_week
 * @property list<array{code: string, name: string, max: int}> $components
 * @property TargetQualification|null $qualification
 * @property bool $is_active
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class ClassSubject extends Model
{
    use Auditable;
    use BelongsToBranch;
    use BelongsToOrganization;

    /** @use HasFactory<ClassSubjectFactory> */
    use HasFactory;

    use HasVisibilityScope;

    protected $table = 'class_subjects';

    protected string $auditModule = 'academic';

    protected string $auditResource = 'class_subject';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'academic_class_id',
        'subject_id',
        'requirement',
        'alternative_set',
        'elective_bucket',
        'periods_per_week',
        'components',
        'qualification',
        'is_active',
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
            'branch_id' => 'integer',
            'academic_class_id' => 'integer',
            'subject_id' => 'integer',
            'requirement' => SubjectRequirement::class,
            'periods_per_week' => 'integer',
            'components' => 'array',
            'qualification' => TargetQualification::class,
            'is_active' => 'boolean',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id')->withTrashed();
    }

    /**
     * @return BelongsTo<AcademicClass, $this>
     */
    public function academicClass(): BelongsTo
    {
        return $this->belongsTo(AcademicClass::class, 'academic_class_id');
    }

    /**
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id')->withTrashed();
    }
}
