<?php

declare(strict_types=1);

namespace Modules\Notification\Console\Commands;

use Illuminate\Console\Command;
use Modules\Notification\Jobs\ReleaseQuietHoursForOrganization;
use Modules\Organization\Enums\OrganizationStatus;
use Modules\Organization\Models\Organization;

/**
 * Fans out one release job per organization; each job checks its own timezone and quiet window,
 * so held messages leave at 07:00 organization time (or the configured end).
 */
final class ReleaseQuietHoursCommand extends Command
{
    protected $signature = 'notifications:release-quiet-hours {--organization= : Only this organization id}';

    protected $description = 'Release notification dispatches held by quiet hours (fan out per organization)';

    public function handle(): int
    {
        $only = $this->option('organization');

        $organizationIds = Organization::query()
            ->whereNotIn('status', [OrganizationStatus::Suspended->value, OrganizationStatus::Archived->value])
            ->when(is_numeric($only), static fn ($query) => $query->whereKey((int) $only))
            ->orderBy('id')
            ->pluck('id');

        foreach ($organizationIds as $organizationId) {
            ReleaseQuietHoursForOrganization::dispatch((int) $organizationId);
        }

        $this->info("Quiet-hours release queued for {$organizationIds->count()} organization(s).");

        return self::SUCCESS;
    }
}
