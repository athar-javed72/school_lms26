<?php

declare(strict_types=1);

namespace Modules\Platform\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\Concerns\HasPublicUlid;
use Modules\Identity\Models\User;
use Modules\Platform\Enums\AnnouncementAudience;

/**
 * @property int $id
 * @property string $uuid
 * @property string $title
 * @property string $body
 * @property AnnouncementAudience $audience
 * @property int|null $plan_id
 * @property CarbonImmutable|null $starts_at
 * @property CarbonImmutable|null $ends_at
 * @property CarbonImmutable|null $published_at
 * @property int $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class PlatformAnnouncement extends Model
{
    use HasPublicUlid;

    protected $table = 'platform_announcements';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'uuid',
        'title',
        'body',
        'audience',
        'plan_id',
        'starts_at',
        'ends_at',
        'published_at',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'audience' => AnnouncementAudience::class,
            'plan_id' => 'integer',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
            'created_by' => 'integer',
        ];
    }

    public function isActiveAt(CarbonImmutable $moment): bool
    {
        if ($this->published_at === null || $this->published_at->gt($moment)) {
            return false;
        }

        if ($this->starts_at !== null && $this->starts_at->gt($moment)) {
            return false;
        }

        return $this->ends_at === null || $this->ends_at->gte($moment);
    }

    /**
     * @return BelongsTo<Plan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'plan_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
