<?php

declare(strict_types=1);

namespace Modules\Core\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

final class PurgeTempFilesCommand extends Command
{
    protected $signature = 'core:purge-temp-files';

    protected $description = 'Purge temporary files older than the configured retention period.';

    public function handle(): int
    {
        $diskName = (string) config('uploads.temp_disk', 'tmp');
        $ttlHours = max(1, (int) config('uploads.temp_ttl_hours', 24));
        $cutoffTimestamp = now()->subHours($ttlHours)->getTimestamp();

        $disk = Storage::disk($diskName);
        $deleted = 0;

        foreach ($disk->allFiles() as $file) {
            if ($file === '.gitignore') {
                continue;
            }

            if ($disk->lastModified($file) <= $cutoffTimestamp) {
                if ($disk->delete($file)) {
                    $deleted++;
                }
            }
        }

        foreach (array_reverse($disk->allDirectories()) as $directory) {
            if ($disk->files($directory) === [] && $disk->directories($directory) === []) {
                $disk->deleteDirectory($directory);
            }
        }

        $this->info("Purged {$deleted} expired temporary file(s).");

        return self::SUCCESS;
    }
}
