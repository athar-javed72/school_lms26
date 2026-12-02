<?php

declare(strict_types=1);

namespace Modules\Organization\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Organization\Enums\InstitutionCurriculum;
use Modules\Organization\Enums\InstitutionType;
use Modules\Organization\Models\Institution;

/**
 * @extends Factory<Institution>
 */
final class InstitutionFactory extends Factory
{
    protected $model = Institution::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->company().' Campus System';

        return [
            'name' => $name,
            'name_ur' => null,
            'short_name' => fake()->lexify('???'),
            'type' => InstitutionType::School,
            'curriculum' => InstitutionCurriculum::National,
            'registration_no' => fake()->numerify('REG-####'),
            'logo_file_id' => null,
            'address' => fake()->streetAddress(),
            'phone' => '+9242'.fake()->numerify('########'),
            'email' => fake()->safeEmail(),
            'is_active' => true,
        ];
    }
}
