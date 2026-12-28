<?php

declare(strict_types=1);

namespace Modules\Academic\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Academic\Database\Factories\AcademicSessionFactory;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Enums\SessionStatus;
use Modules\Core\Concerns\Auditable;
use Modules\Core\Concerns\HasPublicUlid;
use Modules\Core\Concerns\HasVisibilityScope;
use Modules\Core\Tenancy\BelongsToOrganization;
use Modules\Identity\Models\User;
use Modules\Organization\Models\Institution;

/**
 * @property int $id
 * @property string $uuid
 * @property int $organization_id
 * @property int $institution_id
 * @property AcademicTrack $track
 * @property string $name
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property CarbonImmutable|null $admission_opens_on
 * @property CarbonImmutable|null $admission_closes_on
 * @property CarbonImmutable|null $promotion_date
 * @property SessionStatus $status
 * @property int|null $active_marker
 * @property int|null $planning_marker
 * @property CarbonImmutable|null $activated_at
 * @property CarbonImmutable|null $closing_started_at
 * @property CarbonImmutable|null $closed_at
 * @property int|null $closed_by
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class AcademicSession extends Model
{
    use Auditable;
    use BelongsToOrganization;

    /** @use HasFactory<AcademicSessionFactory> */
    use HasFactory;

    use HasPublicUlid;
    use HasVisibilityScope;

    protected $table = 'academic_sessions';

    protected string $auditModule = 'academic';

    protected string $auditResource = 'session';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'institution_id',
        'track',
        'name',
        'starts_on',
        'ends_on',
        'admission_opens_on',
        'admission_closes_on',
        'promotion_date',
        'status',
        'activated_at',
        'closing_started_at',
        'closed_at',
        'closed_by',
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
            'institution_id' => 'integer',
            'track' => AcademicTrack::class,
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'admission_opens_on' => 'immutable_date',
            'admission_closes_on' => 'immutable_date',
            'promotion_date' => 'immutable_date',
            'status' => SessionStatus::class,
            'active_marker' => 'integer',
            'planning_marker' => 'integer',
            'activated_at' => 'immutable_datetime',
            'closing_started_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'closed_by' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Institution, $this>
     */
    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class, 'institution_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}
