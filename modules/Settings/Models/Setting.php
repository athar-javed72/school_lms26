<?php

declare(strict_types=1);

namespace Modules\Settings\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Concerns\HasPublicUlid;
use Modules\Core\Tenancy\BelongsToOrganization;
use Modules\Settings\Casts\JsonValueCast;
use Modules\Settings\Database\Factories\SettingFactory;
use Modules\Settings\Enums\SettingScope;

/**
 * @property int $id
 * @property string $uuid
 * @property int $organization_id
 * @property SettingScope $scope_type
 * @property int $scope_id
 * @property string $setting_key
 * @property mixed $value
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class Setting extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<SettingFactory> */
    use HasFactory;

    use HasPublicUlid;

    protected $table = 'settings';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'scope_type',
        'scope_id',
        'setting_key',
        'value',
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
            'scope_type' => SettingScope::class,
            'scope_id' => 'integer',
            'value' => JsonValueCast::class,
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }
}
