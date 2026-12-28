<?php

declare(strict_types=1);

namespace Modules\Academic\Http\Controllers\App;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Routing\Controller as BaseController;
use Modules\Core\Support\Authorization\InstitutionScope;
use Modules\Organization\Models\Institution;

abstract class Controller extends BaseController
{
    use AuthorizesRequests;

    /**
     * Return active institutions in the current organization that $user may use for $permissionKey (DEC-340).
     *
     * @return Collection<int, Institution>
     */
    protected function allowedInstitutions(?Authenticatable $user, string $permissionKey): Collection
    {
        if (! $user instanceof Authenticatable) {
            return new Collection;
        }

        $ids = app(InstitutionScope::class)->allowedInstitutionIds($user, $permissionKey);

        if ($ids === []) {
            return new Collection;
        }

        $query = Institution::query()
            ->where('is_active', true)
            ->orderBy('name');

        if ($ids !== null) {
            $query->whereIn('id', $ids);
        }

        return $query->get();
    }

    /**
     * Resolve the active institution filter from query param (ULID), restricted to $allowed institutions.
     *
     * @param  Collection<int, Institution>  $allowed
     */
    protected function resolveSelectedInstitution(?string $institutionUuid, Collection $allowed): ?Institution
    {
        if (is_string($institutionUuid) && $institutionUuid !== '') {
            $selected = $allowed->firstWhere('uuid', $institutionUuid);
            if ($selected instanceof Institution) {
                return $selected;
            }
        }

        return $allowed->first();
    }
}
