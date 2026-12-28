<?php

declare(strict_types=1);

namespace Modules\Document\Console\Commands;

use Illuminate\Console\Command;
use Modules\Core\Tenancy\Tenancy;
use Modules\Document\Jobs\PurgeExpiredPrerenderedPdfs;
use Modules\Organization\Models\Organization;

/**
 * Loops organizations and dispatches one PurgeExpiredPrerenderedPdfs job each (Master §8, DEC-215).
 */
final class PurgePrerenderedPdfsCommand extends Command
{
    protected $signature = 'document:purge-prerendered {--organization= : Optional organization ID or slug}';

    protected $description = 'Dispatch per-organization purge jobs for expired pre-rendered batch PDFs (DEC-215).';

    public function handle(): int
    {
        $orgOption = $this->option('organization');
        $query = Organization::query()->orderBy('id');

        if (is_string($orgOption) && $orgOption !== '') {
            $query->where(static function ($q) use ($orgOption): void {
                if (ctype_digit($orgOption)) {
                    $q->whereKey((int) $orgOption);
                } else {
                    $q->where('slug', $orgOption);
                }
            });
        }

        $dispatched = 0;

        foreach ($query->pluck('id') as $orgId) {
            $previous = Tenancy::current()->snapshot();
            Tenancy::actAs((int) $orgId);

            try {
                PurgeExpiredPrerenderedPdfs::dispatch((int) $orgId);
                $dispatched++;
            } finally {
                Tenancy::current()->restore($previous);
                Tenancy::syncLaravelContext(Tenancy::current());
            }
        }

        $this->info("Dispatched {$dispatched} pre-rendered PDF purge job(s).");

        return self::SUCCESS;
    }
}
