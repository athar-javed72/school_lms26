<?php

declare(strict_types=1);

namespace Modules\ImportExport\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Core\Enums\FilePurpose;
use Modules\Core\Models\StoredFile;
use Modules\Identity\Models\User;
use Modules\ImportExport\Enums\ImportJobStatus;
use Modules\ImportExport\Models\ImportJob;

/**
 * @extends Factory<ImportJob>
 */
final class ImportJobFactory extends Factory
{
    protected $model = ImportJob::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::ulid(),
            'import_type' => 'users',
            'user_id' => User::factory(),
            'stored_file_id' => StoredFile::factory()->state(['purpose' => FilePurpose::Import]),
            'column_mapping' => [],
            'options' => ['date_format' => 'Y-m-d', 'duplicate_mode' => 'skip'],
            'status' => ImportJobStatus::Uploaded,
            'total_rows' => 0,
            'valid_rows' => 0,
            'warning_rows' => 0,
            'error_rows' => 0,
            'imported_rows' => 0,
        ];
    }
}
