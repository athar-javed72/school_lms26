<?php

declare(strict_types=1);

namespace Modules\ImportExport\Console\Commands;

use Illuminate\Console\Command;
use Modules\ImportExport\Jobs\PurgeOldImportRows;
use Modules\Organization\Enums\OrganizationStatus;
use Modules\Organization\Models\Organization;

final class PurgeOldImportRowsCommand extends Command
{
    protected $signature = 'import-export:purge-old-rows {--organization= : Only purge for this organization id}';

    protected $description = 'Queue purge of import_job_rows older than 90 days after completion';

    public function handle(): int
    {
        $only = $this->option('organization');

        $organizationIds = Organization::query()
            ->whereNotIn('status', [OrganizationStatus::Archived->value])
            ->when(is_numeric($only), static fn ($q) => $q->whereKey((int) $only))
            ->orderBy('id')
            ->pluck('id');

        foreach ($organizationIds as $organizationId) {
            PurgeOldImportRows::dispatch((int) $organizationId);
        }

        $this->info("Old import row purge queued for {$organizationIds->count()} organization(s).");

        return self::SUCCESS;
    }
}
