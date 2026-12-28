<?php

declare(strict_types=1);

namespace Modules\Academic\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Enums\EducationStage;
use Modules\Academic\Models\EducationLevel;
use Modules\Organization\Models\Institution;

/**
 * @extends Factory<EducationLevel>
 */
final class EducationLevelFactory extends Factory
{
    protected $model = EducationLevel::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $seq = fake()->unique()->numberBetween(1, 999999);

        return [
            'uuid' => (string) Str::ulid(),
            'institution_id' => Institution::factory(),
            'code' => 'L'.str_pad((string) $seq, 6, '0', STR_PAD_LEFT),
            'name' => 'Level '.$seq,
            'name_ur' => 'جماعت '.$seq,
            'display_order' => fake()->numberBetween(1, 50),
            'stage' => EducationStage::Primary,
            'track' => AcademicTrack::Common,
            'grade_equivalent' => fake()->numberBetween(1, 13),
            'is_external_exam_level' => false,
            'has_board_assessment' => false,
            'student_login_default' => true,
            'is_active' => true,
        ];
    }
}
