<?php

declare(strict_types=1);

namespace Modules\Notification\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Concerns\Auditable;
use Modules\Core\Concerns\HasPublicUlid;
use Modules\Core\Tenancy\BelongsToOrganization;
use Modules\Notification\Database\Factories\NotificationProviderFactory;
use Modules\Notification\Enums\NotificationChannel;

/**
 * @property int $id
 * @property string $uuid
 * @property int $organization_id
 * @property NotificationChannel $channel
 * @property string $driver
 * @property string $name
 * @property array<string, mixed> $credentials
 * @property string|null $sender_id
 * @property bool $is_primary
 * @property bool $is_fallback
 * @property bool $is_active
 * @property int|null $rate_limit_per_minute
 * @property CarbonImmutable|null $last_tested_at
 * @property string|null $last_test_status
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class NotificationProvider extends Model
{
    use Auditable;
    use BelongsToOrganization;

    /** @use HasFactory<NotificationProviderFactory> */
    use HasFactory;

    use HasPublicUlid;

    protected $table = 'notification_providers';

    protected string $auditModule = 'notification';

    protected string $auditResource = 'provider';

    /**
     * @var list<string>
     */
    protected array $auditExcluded = ['credentials'];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'channel',
        'driver',
        'name',
        'credentials',
        'sender_id',
        'is_primary',
        'is_fallback',
        'is_active',
        'rate_limit_per_minute',
        'last_tested_at',
        'last_test_status',
        'created_by',
        'updated_by',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['credentials'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'organization_id' => 'integer',
            'channel' => NotificationChannel::class,
            'credentials' => 'encrypted:array',
            'is_primary' => 'boolean',
            'is_fallback' => 'boolean',
            'is_active' => 'boolean',
            'rate_limit_per_minute' => 'integer',
            'last_tested_at' => 'immutable_datetime',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    /**
     * Active providers of a channel in send priority: primary first, fallbacks last.
     *
     * @param  Builder<NotificationProvider>  $query
     * @return Builder<NotificationProvider>
     */
    public function scopeActiveForChannel(Builder $query, NotificationChannel $channel): Builder
    {
        return $query
            ->where('channel', $channel->value)
            ->where('is_active', true)
            ->orderByDesc('is_primary')
            ->orderBy('is_fallback')
            ->orderBy('id');
    }

    protected static function newFactory(): NotificationProviderFactory
    {
        return NotificationProviderFactory::new();
    }
}
