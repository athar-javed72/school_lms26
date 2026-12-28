<?php

declare(strict_types=1);

namespace Modules\Academic\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Models\StudyGroup;
use Modules\Organization\Models\Institution;

/**
 * @extends Factory<StudyGroup>
 */
final class StudyGroupFactory extends Factory
{
    protected $model = StudyGroup::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $seq = fake()->unique()->numberBetween(1, 999999);

        return [
            'uuid' => (string) Str::ulid(),
            'institution_id' => Institution::factory(),
            'code' => 'GRP'.$seq,
            'name' => 'Study Group '.$seq,
            'name_ur' => 'گروپ '.$seq,
            'track' => AcademicTrack::National,
            'is_system' => false,
            'is_active' => true,
        ];
    }
}
