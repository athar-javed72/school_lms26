<?php

declare(strict_types=1);

namespace Modules\Settings\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Settings\Enums\SettingScope;
use Modules\Settings\Models\Setting;

/**
 * @extends Factory<Setting>
 */
final class SettingFactory extends Factory
{
    protected $model = Setting::class;

    private static int $sequence = 0;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $offset = ++self::$sequence;

        return [
            'scope_type' => SettingScope::Organization,
            'scope_id' => $offset,
            'setting_key' => 'isolation.setting_'.$offset,
            'value' => true,
        ];
    }
}
