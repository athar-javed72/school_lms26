<?php

declare(strict_types=1);

namespace Modules\ImportExport\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Core\Contracts\EntitlementChecker;
use Modules\Core\Support\Authorization\BasePolicy;
use Modules\ImportExport\Models\ExportJob;
use Modules\ImportExport\Services\ExportRegistry;

final class ExportJobPolicy extends BasePolicy
{
    public function viewAny(Authenticatable $actor): bool
    {
        return $actor->getAttribute('organization_id') !== null;
    }

    public function view(Authenticatable $actor, ExportJob $job): bool
    {
        $actorOrgId = $actor->getAttribute('organization_id');
        if ($actorOrgId === null || (int) $actorOrgId !== (int) $job->organization_id) {
            return false;
        }

        $actorId = $actor->getAuthIdentifier();
        if (! is_numeric($actorId) || (int) $actorId !== (int) $job->user_id) {
            return false;
        }

        return $this->hasExportAccess($actor, $job);
    }

    public function create(Authenticatable $actor, string $exportType): bool
    {
        $registry = app(ExportRegistry::class);
        if (! $registry->has($exportType)) {
            return false;
        }

        $permission = $registry->get($exportType)->permission();
        $actorOrgId = $actor->getAttribute('organization_id');
        if ($actorOrgId !== null && ! $this->isModuleEnabled((int) $actorOrgId, $permission)) {
            return false;
        }

        return $this->allows($actor, $permission);
    }

    public function download(Authenticatable $actor, ExportJob $job): bool
    {
        return $this->view($actor, $job) && $job->isDownloadable();
    }

    private function hasExportAccess(Authenticatable $actor, ExportJob $job): bool
    {
        $registry = app(ExportRegistry::class);
        if (! $registry->has($job->export_type)) {
            return false;
        }

        $permission = $registry->get($job->export_type)->permission();
        if (! $this->isModuleEnabled((int) $job->organization_id, $permission)) {
            return false;
        }

        $branchId = $job->branch_id ?? $this->tenantContext->activeBranchId;

        return $this->permissions->can($actor, $permission, $branchId);
    }

    private function isModuleEnabled(int $organizationId, string $permission): bool
    {
        $moduleKey = explode('.', $permission)[0];
        if ($moduleKey === '') {
            return false;
        }

        return app(EntitlementChecker::class)->isEnabled($organizationId, $moduleKey);
    }
}
