<?php

declare(strict_types=1);

namespace Modules\ImportExport\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Models\FileAttachment;
use Modules\Core\Models\StoredFile;
use Modules\Core\Tenancy\Tenancy;
use Modules\ImportExport\Enums\ExportJobStatus;
use Modules\ImportExport\Models\ExportJob;

final class PurgeExpiredExports implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public function __construct(
        public readonly int $organizationId,
    ) {
        $this->onQueue('default');
    }

    public function handle(): void
    {
        $previous = Tenancy::current()->snapshot();
        Tenancy::actAs($this->organizationId);

        try {
            $expired = ExportJob::query()
                ->with('storedFile')
                ->where('status', ExportJobStatus::Completed)
                ->whereNotNull('expires_at')
                ->where('expires_at', '<=', now('UTC'))
                ->get();

            foreach ($expired as $job) {
                $file = $job->storedFile;
                $job->stored_file_id = null;
                $job->status = ExportJobStatus::Expired;
                $job->save();

                if ($file instanceof StoredFile) {
                    Storage::disk($file->disk)->delete($file->path);
                    FileAttachment::query()->where('stored_file_id', $file->id)->delete();
                    $file->delete();
                }
            }
        } finally {
            Tenancy::current()->restore($previous);
            Tenancy::syncLaravelContext(Tenancy::current());
        }
    }
}
