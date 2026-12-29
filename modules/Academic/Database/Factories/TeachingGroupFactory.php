<?php

declare(strict_types=1);

namespace Modules\Academic\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Academic\Models\AcademicClass;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\Subject;
use Modules\Academic\Models\TeachingGroup;

/**
 * @extends Factory<TeachingGroup>
 */
final class TeachingGroupFactory extends Factory
{
    protected $model = TeachingGroup::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $seq = fake()->unique()->numberBetween(1, 999999);

        return [
            'uuid' => (string) Str::ulid(),
            'academic_class_id' => AcademicClass::factory(),
            'academic_session_id' => AcademicSession::factory(),
            'subject_id' => Subject::factory(),
            'name' => 'Set '.$seq,
            'capacity' => 30,
            'room_id' => null,
            'is_active' => true,
        ];
    }
}
