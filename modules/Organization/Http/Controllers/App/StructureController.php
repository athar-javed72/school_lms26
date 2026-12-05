<?php

declare(strict_types=1);

namespace Modules\Organization\Http\Controllers\App;

use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Department;
use Modules\Organization\Models\Institution;

final class StructureController extends Controller
{
    public function show(): View
    {
        Gate::authorize('organization.institution.view');

        return view('organization::app.structure.show', [
            'organization' => $this->organization(),
            'institutions' => Institution::query()->withCount('branches')->orderBy('name')->get(),
            'branches' => Branch::query()->orderBy('name')->get(),
            'departments' => Department::query()->orderBy('name')->get(),
        ]);
    }
}
