<?php

declare(strict_types=1);

namespace Modules\Academic\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Academic\Database\Factories\SectionFactory;
use Modules\Academic\Enums\SectionWing;
use Modules\Core\Concerns\Auditable;
use Modules\Core\Concerns\HasPublicUlid;
use Modules\Core\Concerns\HasVisibilityScope;
use Modules\Core\Tenancy\BelongsToBranch;
use Modules\Core\Tenancy\BelongsToOrganization;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Room;
use Modules\Organization\Models\Shift;

/**
 * @property int $id
 * @property string $uuid
 * @property int $organization_id
 * @property int $branch_id
 * @property int $academic_class_id
 * @property int $academic_session_id
 * @property string $name
 * @property int $capacity
 * @property int|null $shift_id
 * @property SectionWing|null $wing
 * @property int|null $class_teacher_employee_id
 * @property int|null $room_id
 * @property int $display_order
 * @property bool $is_active
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 * @property int|null $deleted_by
 */
final class Section extends Model
{
    use Auditable;
    use BelongsToBranch;
    use BelongsToOrganization;

    /** @use HasFactory<SectionFactory> */
    use HasFactory;

    use HasPublicUlid;
    use HasVisibilityScope;
    use SoftDeletes;

    protected $table = 'sections';

    protected string $auditModule = 'academic';

    protected string $auditResource = 'section';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'academic_class_id',
        'academic_session_id',
        'name',
        'capacity',
        'shift_id',
        'wing',
        'class_teacher_employee_id',
        'room_id',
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
            'academic_class_id' => 'integer',
            'academic_session_id' => 'integer',
            'capacity' => 'integer',
            'shift_id' => 'integer',
            'wing' => SectionWing::class,
            'class_teacher_employee_id' => 'integer',
            'room_id' => 'integer',
            'display_order' => 'integer',
            'is_active' => 'boolean',
            'created_by' => 'integer',
            'updated_by' => 'integer',
            'deleted_by' => 'integer',
            'deleted_at' => 'immutable_datetime',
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
     * @return BelongsTo<AcademicSession, $this>
     */
    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class, 'academic_session_id');
    }

    /**
     * @return BelongsTo<Shift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'shift_id')->withTrashed();
    }

    /**
     * @return BelongsTo<Room, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'room_id')->withTrashed();
    }
}
