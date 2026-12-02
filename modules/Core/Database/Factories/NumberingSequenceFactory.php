<?php

declare(strict_types=1);

namespace Modules\Core\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Core\Enums\NumberingResetPolicy;
use Modules\Core\Enums\NumberingScopeType;
use Modules\Core\Models\NumberingSequence;
use Modules\Core\Tenancy\Tenancy;

/**
 * @extends Factory<NumberingSequence>
 */
final class NumberingSequenceFactory extends Factory
{
    protected $model = NumberingSequence::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sequence_key' => 'seq_'.Str::lower(Str::random(10)),
            'scope_type' => NumberingScopeType::Organization,
            'scope_id' => static fn (): int => Tenancy::current()->requireOrganization(),
            'period_key' => '',
            'format' => '{YYYY}-{SEQ:5}',
            'next_value' => 1,
            'padding' => 5,
            'is_gapless' => false,
            'reset_policy' => NumberingResetPolicy::Never,
        ];
    }
}
