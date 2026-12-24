<?php

declare(strict_types=1);

namespace Modules\ImportExport\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Core\Support\Authorization\BasePolicy;
use Modules\ImportExport\Models\ImportMapping;
use Modules\ImportExport\Services\ImportRegistry;

final class ImportMappingPolicy extends BasePolicy
{
    public function viewAny(Authenticatable $actor): bool
    {
        return app(ImportRegistry::class)->hasAnyPermission($actor, $this->permissions);
    }

    public function view(Authenticatable $actor, ImportMapping $mapping): bool
    {
        return $this->canForType($actor, $mapping);
    }

    public function create(Authenticatable $actor, ?string $importType = null): bool
    {
        $registry = app(ImportRegistry::class);

        if ($importType !== null && $importType !== '') {
            return $registry->has($importType)
                && $this->allows($actor, $registry->get($importType)->permission());
        }

        return $registry->hasAnyPermission($actor, $this->permissions);
    }

    public function update(Authenticatable $actor, ImportMapping $mapping): bool
    {
        return $this->canForType($actor, $mapping);
    }

    public function delete(Authenticatable $actor, ImportMapping $mapping): bool
    {
        return $this->canForType($actor, $mapping);
    }

    private function canForType(Authenticatable $actor, ImportMapping $mapping): bool
    {
        $actorOrgId = $actor->getAttribute('organization_id');
        if ($actorOrgId !== null && (int) $actorOrgId !== (int) $mapping->organization_id) {
            return false;
        }

        $registry = app(ImportRegistry::class);
        if (! $registry->has($mapping->import_type)) {
            return false;
        }

        return $this->allows($actor, $registry->get($mapping->import_type)->permission());
    }
}
