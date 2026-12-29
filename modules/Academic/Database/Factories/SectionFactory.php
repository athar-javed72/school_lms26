<?php

declare(strict_types=1);

namespace Modules\Academic\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Academic\Enums\SectionWing;
use Modules\Academic\Models\AcademicClass;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\Section;

/**
 * @extends Factory<Section>
 */
final class SectionFactory extends Factory
{
    protected $model = Section::class;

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
            'name' => 'S'.$seq,
            'capacity' => 40,
            'shift_id' => null,
            'wing' => SectionWing::Combined,
            'class_teacher_employee_id' => null,
            'room_id' => null,
            'display_order' => 10,
            'is_active' => true,
        ];
    }
}
