<?php

declare(strict_types=1);

namespace Modules\ImportExport\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\ImportExport\Enums\ImportJobRowStatus;
use Modules\ImportExport\Models\ImportJob;
use Modules\ImportExport\Models\ImportJobRow;

/**
 * @extends Factory<ImportJobRow>
 */
final class ImportJobRowFactory extends Factory
{
    protected $model = ImportJobRow::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'import_job_id' => ImportJob::factory(),
            'row_number' => fake()->unique()->numberBetween(2, 100000),
            'status' => ImportJobRowStatus::Valid,
            'data' => ['name' => fake()->name()],
            'messages' => null,
        ];
    }
}
