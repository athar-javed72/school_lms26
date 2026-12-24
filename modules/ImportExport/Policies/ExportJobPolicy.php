<?php

declare(strict_types=1);

namespace Modules\ImportExport\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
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

        return is_numeric($actorId) && (int) $actorId === (int) $job->user_id;
    }

    public function create(Authenticatable $actor, string $exportType): bool
    {
        $registry = app(ExportRegistry::class);
        if (! $registry->has($exportType)) {
            return false;
        }

        return $this->allows($actor, $registry->get($exportType)->permission());
    }

    public function download(Authenticatable $actor, ExportJob $job): bool
    {
        return $this->view($actor, $job) && $job->isDownloadable();
    }
}
