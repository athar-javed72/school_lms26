<?php

declare(strict_types=1);

namespace Modules\Academic\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\StudyGroup;
use Modules\Academic\Models\StudyGroupLevel;
use Modules\Organization\Models\Institution;

/**
 * @extends Factory<StudyGroupLevel>
 */
final class StudyGroupLevelFactory extends Factory
{
    protected $model = StudyGroupLevel::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $institution = Institution::factory();

        return [
            'study_group_id' => StudyGroup::factory()->for($institution),
            'education_level_id' => EducationLevel::factory()->for($institution),
        ];
    }
}
