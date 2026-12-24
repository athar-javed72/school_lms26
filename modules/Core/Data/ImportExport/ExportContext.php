<?php

declare(strict_types=1);

namespace Modules\Core\Data\ImportExport;

use Illuminate\Contracts\Auth\Authenticatable;

final readonly class ExportContext
{
    /**
     * @param  array<string, bool>  $permissions
     */
    public function __construct(
        public int $organizationId,
        public ?int $branchId,
        public Authenticatable $user,
        public int $exportJobId,
        public string $exportJobUuid,
        public string $locale = 'en',
        public bool $canViewFullPii = false,
        public bool $masksRestricted = false,
        public array $permissions = [],
    ) {}

    public function canViewFull(?string $permission): bool
    {
        if ($this->masksRestricted) {
            return false;
        }

        if ($permission === null || $permission === '') {
            return true;
        }

        if ($permission === 'core.pii.view_full') {
            return $this->canViewFullPii;
        }

        return $this->permissions[$permission] ?? false;
    }
}
