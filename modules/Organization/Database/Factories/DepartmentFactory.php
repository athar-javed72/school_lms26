<?php

declare(strict_types=1);

namespace Modules\Organization\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Department;

/**
 * @extends Factory<Department>
 */
final class DepartmentFactory extends Factory
{
    protected $model = Department::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => null,
            'name' => fake()->unique()->words(2, true).' Department',
            'name_ur' => null,
            'code' => 'DPT-'.Str::upper(Str::random(4)),
        ];
    }

    public function forBranch(Branch $branch): self
    {
        return $this->state(fn (): array => [
            'branch_id' => $branch->id,
        ]);
    }
}
