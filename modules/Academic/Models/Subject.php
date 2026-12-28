<?php

declare(strict_types=1);

namespace Modules\Academic\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Academic\Database\Factories\SubjectFactory;
use Modules\Academic\Enums\SubjectType;
use Modules\Core\Concerns\Auditable;
use Modules\Core\Concerns\HasPublicUlid;
use Modules\Core\Concerns\HasVisibilityScope;
use Modules\Core\Tenancy\BelongsToOrganization;
use Modules\Organization\Models\Department;
use Modules\Organization\Models\Institution;

/**
 * @property int $id
 * @property string $uuid
 * @property int $organization_id
 * @property int $institution_id
 * @property string $code
 * @property string $name
 * @property string $name_ur
 * @property SubjectType $type
 * @property list<array{code: string, name: string, max: int}> $default_components
 * @property bool $is_board_subject
 * @property int|null $department_id
 * @property string|null $color
 * @property bool $is_active
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 * @property int|null $deleted_by
 */
final class Subject extends Model
{
    use Auditable;
    use BelongsToOrganization;

    /** @use HasFactory<SubjectFactory> */
    use HasFactory;

    use HasPublicUlid;
    use HasVisibilityScope;
    use SoftDeletes;

    protected $table = 'subjects';

    protected string $auditModule = 'academic';

    protected string $auditResource = 'subject';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'institution_id',
        'code',
        'name',
        'name_ur',
        'type',
        'default_components',
        'is_board_subject',
        'department_id',
        'color',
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
            'type' => SubjectType::class,
            'default_components' => 'array',
            'is_board_subject' => 'boolean',
            'department_id' => 'integer',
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
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    /**
     * @return HasMany<StudyGroupSubject, $this>
     */
    public function groupSubjects(): HasMany
    {
        return $this->hasMany(StudyGroupSubject::class, 'subject_id');
    }
}
