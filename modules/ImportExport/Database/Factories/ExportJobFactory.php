<?php

declare(strict_types=1);

namespace Modules\ImportExport\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Identity\Models\User;
use Modules\ImportExport\Enums\ExportFormat;
use Modules\ImportExport\Enums\ExportJobStatus;
use Modules\ImportExport\Models\ExportJob;

/**
 * @extends Factory<ExportJob>
 */
final class ExportJobFactory extends Factory
{
    protected $model = ExportJob::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::ulid(),
            'export_type' => 'audit_log',
            'user_id' => User::factory(),
            'filters' => [],
            'format' => ExportFormat::Xlsx,
            'status' => ExportJobStatus::Queued,
        ];
    }
}
