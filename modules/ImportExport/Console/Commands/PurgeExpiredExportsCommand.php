<?php

declare(strict_types=1);

namespace Modules\ImportExport\Console\Commands;

use Illuminate\Console\Command;
use Modules\ImportExport\Jobs\PurgeExpiredExports;
use Modules\Organization\Enums\OrganizationStatus;
use Modules\Organization\Models\Organization;

final class PurgeExpiredExportsCommand extends Command
{
    protected $signature = 'import-export:purge-expired {--organization= : Only purge for this organization id}';

    protected $description = 'Queue removal of expired export files (older than 24 hours)';

    public function handle(): int
    {
        $only = $this->option('organization');

        $organizationIds = Organization::query()
            ->whereNotIn('status', [OrganizationStatus::Archived->value])
            ->when(is_numeric($only), static fn ($q) => $q->whereKey((int) $only))
            ->orderBy('id')
            ->pluck('id');

        foreach ($organizationIds as $organizationId) {
            PurgeExpiredExports::dispatch((int) $organizationId);
        }

        $this->info("Expired export purge queued for {$organizationIds->count()} organization(s).");

        return self::SUCCESS;
    }
}
