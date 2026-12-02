<?php

declare(strict_types=1);

namespace Modules\Core\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Database\Factories\IdempotencyKeyFactory;
use Modules\Core\Tenancy\BelongsToOrganization;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $user_id
 * @property string $idempotency_key
 * @property string $route_name
 * @property string $request_hash
 * @property int|null $response_status
 * @property string|null $response_ref_type
 * @property int|null $response_ref_id
 * @property CarbonImmutable $expires_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class IdempotencyKey extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<IdempotencyKeyFactory> */
    use HasFactory;

    protected $table = 'idempotency_keys';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'idempotency_key',
        'route_name',
        'request_hash',
        'response_status',
        'response_ref_type',
        'response_ref_id',
        'expires_at',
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
            'response_status' => 'integer',
            'response_ref_id' => 'integer',
            'expires_at' => 'immutable_datetime',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }
}
