<?php

declare(strict_types=1);

namespace Modules\Academic\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Academic\Enums\SubjectRequirement;
use Modules\Academic\Models\AcademicClass;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\Subject;

/**
 * @extends Factory<ClassSubject>
 */
final class ClassSubjectFactory extends Factory
{
    protected $model = ClassSubject::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'academic_class_id' => AcademicClass::factory(),
            'subject_id' => Subject::factory(),
            'requirement' => SubjectRequirement::Compulsory,
            'alternative_set' => null,
            'elective_bucket' => null,
            'periods_per_week' => 5,
            'components' => [['code' => 'TH', 'name' => 'Theory', 'max' => 100]],
            'qualification' => null,
            'is_active' => true,
        ];
    }
}
