<?php

declare(strict_types=1);

namespace Modules\Identity\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Modules\Identity\Enums\OtpChannel;
use Modules\Identity\Enums\OtpPurpose;

/**
 * @property int $id
 * @property int|null $organization_id
 * @property int|null $user_id
 * @property OtpChannel $channel
 * @property string $destination
 * @property OtpPurpose $purpose
 * @property string $code_hash
 * @property int $attempts
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $consumed_at
 * @property string|null $ip_address
 * @property CarbonImmutable $created_at
 */
final class OneTimePassword extends Model
{
    public $timestamps = false;

    protected $table = 'one_time_passwords';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'organization_id',
        'user_id',
        'channel',
        'destination',
        'purpose',
        'code_hash',
        'attempts',
        'expires_at',
        'consumed_at',
        'ip_address',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'organization_id' => 'integer',
            'user_id' => 'integer',
            'channel' => OtpChannel::class,
            'purpose' => OtpPurpose::class,
            'attempts' => 'integer',
            'expires_at' => 'immutable_datetime',
            'consumed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
