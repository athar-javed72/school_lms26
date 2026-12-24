<?php

declare(strict_types=1);

namespace Modules\ImportExport\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\ImportExport\Models\ImportMapping;

/**
 * @extends Factory<ImportMapping>
 */
final class ImportMappingFactory extends Factory
{
    protected $model = ImportMapping::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::ulid(),
            'import_type' => 'users',
            'name' => 'Mapping '.fake()->unique()->lexify('??????'),
            'mapping' => [
                'Name' => 'name',
                'Email' => 'email',
            ],
        ];
    }
}
