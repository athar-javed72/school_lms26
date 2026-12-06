<?php

declare(strict_types=1);

namespace Modules\Settings\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Settings\Models\TranslationOverride;

/**
 * @extends Factory<TranslationOverride>
 */
final class TranslationOverrideFactory extends Factory
{
    protected $model = TranslationOverride::class;

    private static int $sequence = 0;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $offset = ++self::$sequence;

        return [
            'locale' => 'en',
            'translation_key' => 'terms.isolation_'.$offset,
            'value' => 'Isolation '.$offset,
        ];
    }
}
