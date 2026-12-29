<?php

declare(strict_types=1);

namespace Modules\Academic\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Academic\Enums\SubjectType;
use Modules\Academic\Models\Subject;
use Modules\Organization\Models\Institution;

/**
 * @extends Factory<Subject>
 */
final class SubjectFactory extends Factory
{
    protected $model = Subject::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $seq = fake()->unique()->numberBetween(1, 999999);

        return [
            'uuid' => (string) Str::ulid(),
            'institution_id' => Institution::factory(),
            'code' => 'SB'.$seq,
            'name' => 'Subject '.$seq,
            'name_ur' => 'مضمون '.$seq,
            'type' => SubjectType::Theory,
            'default_components' => [
                ['code' => 'TH', 'name' => 'Theory', 'max' => 100],
            ],
            'is_board_subject' => true,
            'department_id' => null,
            'color' => null,
            'is_active' => true,
        ];
    }
}
