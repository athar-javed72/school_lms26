<?php

declare(strict_types=1);

namespace Modules\Notification\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\Tenancy\BelongsToOrganization;
use Modules\Identity\Models\User;
use Modules\Notification\Database\Factories\NotificationPreferenceFactory;
use Modules\Notification\Enums\NotificationChannel;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $user_id
 * @property string $event_key
 * @property NotificationChannel $channel
 * @property bool $is_enabled
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $user
 */
final class NotificationPreference extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<NotificationPreferenceFactory> */
    use HasFactory;

    protected $table = 'notification_preferences';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'event_key',
        'channel',
        'is_enabled',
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
            'user_id' => 'integer',
            'channel' => NotificationChannel::class,
            'is_enabled' => 'boolean',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    protected static function newFactory(): NotificationPreferenceFactory
    {
        return NotificationPreferenceFactory::new();
    }
}
