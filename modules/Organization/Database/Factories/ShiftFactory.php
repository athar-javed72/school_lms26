<?php

declare(strict_types=1);

namespace Modules\Organization\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Shift;

/**
 * @extends Factory<Shift>
 */
final class ShiftFactory extends Factory
{
    protected $model = Shift::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Morning '.fake()->unique()->lexify('???'),
            'name_ur' => null,
            'starts_at' => '08:00:00',
            'ends_at' => '13:30:00',
            'working_days' => ['mon', 'tue', 'wed', 'thu', 'fri', 'sat'],
            'is_default' => false,
        ];
    }

    public function default(): self
    {
        return $this->state(fn (): array => [
            'is_default' => true,
        ]);
    }

    public function forBranch(Branch $branch): self
    {
        return $this->afterMaking(function (Shift $shift) use ($branch): void {
            $shift->branch_id = $branch->id;
        });
    }
}
