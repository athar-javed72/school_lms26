<?php

declare(strict_types=1);

namespace Modules\Academic\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\EducationLevelProgression;
use Modules\Organization\Models\Institution;

/**
 * @extends Factory<EducationLevelProgression>
 */
final class EducationLevelProgressionFactory extends Factory
{
    protected $model = EducationLevelProgression::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $institution = Institution::factory();

        return [
            'from_level_id' => EducationLevel::factory()->for($institution),
            'to_level_id' => EducationLevel::factory()->for($institution),
            'track' => AcademicTrack::Common,
            'is_default' => false,
        ];
    }
}
