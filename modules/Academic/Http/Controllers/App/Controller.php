<?php

declare(strict_types=1);

namespace Modules\Academic\Http\Controllers\App;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Routing\Controller as BaseController;
use Modules\Organization\Models\Institution;

abstract class Controller extends BaseController
{
    use AuthorizesRequests;

    /**
     * Resolve the active institution filter from query param (ULID), falling back to the first active institution.
     */
    protected function resolveSelectedInstitution(?string $institutionUuid): ?Institution
    {
        if (is_string($institutionUuid) && $institutionUuid !== '') {
            $selected = Institution::query()
                ->where('uuid', $institutionUuid)
                ->first();

            if ($selected instanceof Institution) {
                return $selected;
            }
        }

        return Institution::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->first();
    }
}
