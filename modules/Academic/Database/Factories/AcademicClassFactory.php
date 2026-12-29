<?php

declare(strict_types=1);

namespace Modules\Academic\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Academic\Models\AcademicClass;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\StudyGroup;

/**
 * @extends Factory<AcademicClass>
 */
final class AcademicClassFactory extends Factory
{
    protected $model = AcademicClass::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $seq = fake()->unique()->numberBetween(1, 999999);

        return [
            'uuid' => (string) Str::ulid(),
            'academic_session_id' => AcademicSession::factory(),
            'education_level_id' => EducationLevel::factory(),
            'study_group_id' => StudyGroup::factory(),
            'name' => 'Class '.$seq,
            'name_ur' => 'جماعت '.$seq,
            'display_order' => 10,
            'is_active' => true,
        ];
    }
}
