<?php

declare(strict_types=1);

namespace Modules\Academic\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Academic\Database\Factories\EducationLevelProgressionFactory;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Core\Concerns\Auditable;
use Modules\Core\Concerns\HasVisibilityScope;
use Modules\Core\Tenancy\BelongsToOrganization;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $from_level_id
 * @property int $to_level_id
 * @property AcademicTrack $track
 * @property bool $is_default
 * @property int|null $default_marker
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class EducationLevelProgression extends Model
{
    use Auditable;
    use BelongsToOrganization;

    /** @use HasFactory<EducationLevelProgressionFactory> */
    use HasFactory;

    use HasVisibilityScope;

    protected $table = 'education_level_progressions';

    protected string $auditModule = 'academic';

    protected string $auditResource = 'education_level_progression';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'from_level_id',
        'to_level_id',
        'track',
        'is_default',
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
            'from_level_id' => 'integer',
            'to_level_id' => 'integer',
            'track' => AcademicTrack::class,
            'is_default' => 'boolean',
            'default_marker' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<EducationLevel, $this>
     */
    public function fromLevel(): BelongsTo
    {
        return $this->belongsTo(EducationLevel::class, 'from_level_id');
    }

    /**
     * @return BelongsTo<EducationLevel, $this>
     */
    public function toLevel(): BelongsTo
    {
        return $this->belongsTo(EducationLevel::class, 'to_level_id');
    }
}
