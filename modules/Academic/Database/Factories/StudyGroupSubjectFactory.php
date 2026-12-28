<?php

declare(strict_types=1);

namespace Modules\Academic\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Academic\Enums\SubjectRequirement;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\StudyGroup;
use Modules\Academic\Models\StudyGroupSubject;
use Modules\Academic\Models\Subject;
use Modules\Organization\Models\Institution;

/**
 * @extends Factory<StudyGroupSubject>
 */
final class StudyGroupSubjectFactory extends Factory
{
    protected $model = StudyGroupSubject::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $institution = Institution::factory();

        return [
            'study_group_id' => StudyGroup::factory()->for($institution),
            'education_level_id' => EducationLevel::factory()->for($institution),
            'subject_id' => Subject::factory()->for($institution),
            'requirement' => SubjectRequirement::Compulsory,
            'alternative_set' => null,
            'elective_bucket' => null,
            'default_periods_per_week' => 5,
            'default_components' => null,
            'default_qualification' => null,
            'sort_order' => 10,
        ];
    }
}
