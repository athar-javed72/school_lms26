<?php

declare(strict_types=1);

namespace Modules\Organization\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Modules\Organization\Actions\SaveDepartment;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Department;

final class DepartmentController extends Controller
{
    public function index(): View
    {
        Gate::authorize('organization.department.view');

        return view('organization::app.departments.index', [
            'departments' => Department::query()->orderBy('name')->get(),
            'branches' => Branch::query()->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, SaveDepartment $action): RedirectResponse
    {
        Gate::authorize('organization.department.create');
        $data = $this->validated($request);
        $action->execute(null, $this->branchId($data['branch_uuid'] ?? null), $data['name'], $data['name_ur'] ?? null, $data['code'] ?? null);

        return back()->with('toast', __('organization::screens.departments.saved'));
    }

    public function update(Request $request, Department $department, SaveDepartment $action): RedirectResponse
    {
        Gate::authorize('organization.department.update');
        $data = $this->validated($request);
        $action->execute($department, $this->branchId($data['branch_uuid'] ?? null), $data['name'], $data['name_ur'] ?? null, $data['code'] ?? null);

        return back()->with('toast', __('organization::screens.departments.saved'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'name_ur' => ['nullable', 'string', 'max:200'],
            'code' => ['nullable', 'string', 'max:20'],
            'branch_uuid' => ['nullable', 'string'],
        ]);
    }

    private function branchId(?string $uuid): ?int
    {
        if ($uuid === null || $uuid === '') {
            return null;
        }

        return (int) Branch::query()->where('uuid', $uuid)->firstOrFail()->id;
    }
}
