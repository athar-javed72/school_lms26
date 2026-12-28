<?php

declare(strict_types=1);

namespace Modules\Academic\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\StudyGroup;
use Modules\Academic\Models\StudyGroupElectiveBucket;
use Modules\Organization\Models\Institution;

/**
 * @extends Factory<StudyGroupElectiveBucket>
 */
final class StudyGroupElectiveBucketFactory extends Factory
{
    protected $model = StudyGroupElectiveBucket::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $seq = fake()->unique()->numberBetween(1, 999999);
        $institution = Institution::factory();

        return [
            'study_group_id' => StudyGroup::factory()->for($institution),
            'education_level_id' => EducationLevel::factory()->for($institution),
            'bucket_code' => 'bucket_'.$seq,
            'label' => 'Elective Bucket '.$seq,
            'label_ur' => 'اختیاری گروپ '.$seq,
            'min_choices' => 1,
            'max_choices' => 1,
            'timetable_block_label' => null,
        ];
    }
}
