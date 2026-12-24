<?php

declare(strict_types=1);

namespace Modules\ImportExport\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Core\Support\Authorization\BasePolicy;
use Modules\ImportExport\Models\ImportJob;
use Modules\ImportExport\Services\ImportRegistry;

final class ImportJobPolicy extends BasePolicy
{
    public function viewAny(Authenticatable $actor): bool
    {
        return $this->allows($actor, 'import_export.history.view');
    }

    public function view(Authenticatable $actor, ImportJob $job): bool
    {
        $actorOrgId = $actor->getAttribute('organization_id');
        if ($actorOrgId !== null && (int) $actorOrgId !== (int) $job->organization_id) {
            return false;
        }

        $actorId = $actor->getAuthIdentifier();
        if (is_numeric($actorId) && (int) $actorId === (int) $job->user_id) {
            return true;
        }

        return $this->allows($actor, 'import_export.history.view', $job);
    }

    public function create(Authenticatable $actor, ?string $importType = null): bool
    {
        $registry = app(ImportRegistry::class);

        if ($importType !== null && $importType !== '') {
            if (! $registry->has($importType)) {
                return false;
            }

            $definition = $registry->get($importType);

            return $this->allows($actor, $definition->permission());
        }

        return $registry->hasAnyPermission($actor, $this->permissions);
    }

    public function manage(Authenticatable $actor, ImportJob $job): bool
    {
        $actorOrgId = $actor->getAttribute('organization_id');
        if ($actorOrgId !== null && (int) $actorOrgId !== (int) $job->organization_id) {
            return false;
        }

        $actorId = $actor->getAuthIdentifier();
        if (! is_numeric($actorId) || (int) $actorId !== (int) $job->user_id) {
            return false;
        }

        return $this->create($actor, $job->import_type);
    }
}
