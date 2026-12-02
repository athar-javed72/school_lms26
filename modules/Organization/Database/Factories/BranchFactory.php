<?php

declare(strict_types=1);

namespace Modules\Organization\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Organization\Enums\BranchStatus;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Institution;

/**
 * @extends Factory<Branch>
 */
final class BranchFactory extends Factory
{
    protected $model = Branch::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'institution_id' => static function (): int {
                $existing = Institution::query()->value('id');

                return $existing !== null ? (int) $existing : (int) Institution::factory()->create()->id;
            },
            'code' => 'BR-'.Str::upper(Str::random(6)),
            'name' => fake()->city().' Branch',
            'name_ur' => null,
            'address' => fake()->streetAddress(),
            'city' => 'Lahore',
            'district' => 'Lahore',
            'phone' => '+9242'.fake()->numerify('########'),
            'email' => fake()->safeEmail(),
            'latitude' => null,
            'longitude' => null,
            'geofence_radius_m' => null,
            'available_wings' => ['combined'],
            'opened_on' => now()->subYears(2)->toDateString(),
            'status' => BranchStatus::Active,
            'deactivated_at' => null,
        ];
    }

    public function forInstitution(Institution $institution): self
    {
        return $this->state(fn (): array => [
            'institution_id' => $institution->id,
        ]);
    }

    public function inactive(): self
    {
        return $this->state(fn (): array => [
            'status' => BranchStatus::Inactive,
            'deactivated_at' => now(),
        ]);
    }
}
