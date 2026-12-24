<?php

declare(strict_types=1);

namespace Modules\ImportExport\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Modules\Core\Concerns\DispatchesWithTenant;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Contracts\Authorization\PermissionChecker;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Data\ImportExport\ExportContext;
use Modules\Identity\Models\User;
use Modules\ImportExport\Enums\ExportJobStatus;
use Modules\ImportExport\Events\ExportReady;
use Modules\ImportExport\Models\ExportJob;
use Modules\ImportExport\Services\ExportRegistry;
use Modules\ImportExport\Services\ExportWriter;
use Throwable;

final class BuildExport implements ShouldQueue
{
    use Dispatchable;
    use DispatchesWithTenant;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(
        public readonly int $exportJobId,
        public readonly string $locale = 'en',
        public readonly bool $masksRestricted = false,
    ) {
        $this->onQueue('exports');
        $this->captureTenantContext();
    }

    public function handle(
        ExportRegistry $registry,
        ExportWriter $writer,
        PermissionChecker $permissions,
        AuditRecorder $auditRecorder,
    ): void {
        $job = ExportJob::query()->find($this->exportJobId);
        if (! $job instanceof ExportJob) {
            return;
        }

        $user = User::query()->find($job->user_id);
        if (! $user instanceof User) {
            $job->status = ExportJobStatus::Failed;
            $job->finished_at = now('UTC')->toImmutable();
            $job->save();

            return;
        }

        $job->status = ExportJobStatus::Processing;
        $job->save();

        try {
            $definition = $registry->get($job->export_type);
            $canViewFullPii = ! $this->masksRestricted && $permissions->can($user, 'core.pii.view_full', $job->branch_id);

            $columnPermissions = [];
            foreach ($definition->columns() as $col) {
                $perm = $col->fullViewPermission;
                if ($perm !== null && $perm !== '' && ! array_key_exists($perm, $columnPermissions)) {
                    $columnPermissions[$perm] = ! $this->masksRestricted && $permissions->can($user, $perm, $job->branch_id);
                }
            }

            $context = new ExportContext(
                organizationId: (int) $job->organization_id,
                branchId: $job->branch_id,
                user: $user,
                exportJobId: (int) $job->id,
                exportJobUuid: $job->uuid,
                locale: $this->locale === 'ur' ? 'ur' : 'en',
                canViewFullPii: $canViewFullPii,
                masksRestricted: $this->masksRestricted,
                permissions: $columnPermissions,
            );

            $written = $writer->write($job, $definition, $context);
            $expiryHours = (int) config('import_export.export_expiry_hours', 24);
            $expiresAt = now('UTC')->toImmutable()->addHours($expiryHours);

            $job->stored_file_id = $written['file']->id;
            $job->row_count = $written['row_count'];
            $job->expires_at = $expiresAt;
            $job->status = ExportJobStatus::Completed;
            $job->finished_at = now('UTC')->toImmutable();
            $job->save();

            $auditRecorder->record(new AuditEntry(
                action: 'import_export.export_job.completed',
                module: 'import_export',
                auditableType: 'export_job',
                auditableId: (int) $job->id,
                auditableUuid: $job->uuid,
                newValues: [
                    'export_type' => $job->export_type,
                    'format' => $job->format->value,
                    'filters' => $job->filters,
                    'row_count' => $written['row_count'],
                    'masked' => ! $canViewFullPii,
                ],
                metadata: [
                    'organization_id' => (int) $job->organization_id,
                    'user_id' => (int) $job->user_id,
                ],
            ));

            event(new ExportReady(
                organizationId: (int) $job->organization_id,
                exportJobId: (int) $job->id,
                exportJobUuid: $job->uuid,
                exportType: $job->export_type,
                userId: (int) $job->user_id,
                rowCount: $written['row_count'],
                format: $job->format->value,
                expiresAtIso: $expiresAt->toIso8601String(),
            ));
        } catch (Throwable $e) {
            Log::error('Export job failed', [
                'export_job_id' => $job->id,
                'export_type' => $job->export_type,
                'error' => $e->getMessage(),
            ]);

            $job->status = ExportJobStatus::Failed;
            $job->finished_at = now('UTC')->toImmutable();
            $job->save();
        }
    }
}
