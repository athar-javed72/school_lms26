<?php

declare(strict_types=1);

namespace Modules\Organization\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Modules\Organization\Actions\CreateBranch;
use Modules\Organization\Actions\DeactivateBranch;
use Modules\Organization\Actions\UpdateBranch;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Institution;

final class BranchController extends Controller
{
    public function index(): View
    {
        Gate::authorize('organization.branch.view');

        return view('organization::app.branches.index', [
            'branches' => Branch::query()->with('institution')->orderBy('name')->get(),
            'institutions' => Institution::query()->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, CreateBranch $action): RedirectResponse
    {
        Gate::authorize('organization.branch.create');

        $data = $request->validate([
            'institution_uuid' => ['required', 'string'],
            'code' => ['required', 'string', 'max:20'],
            'name' => ['required', 'string', 'max:200'],
            'name_ur' => ['nullable', 'string', 'max:200'],
            'address' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
        ]);

        $institution = Institution::query()->where('uuid', $data['institution_uuid'])->firstOrFail();

        $action->execute(
            institution: $institution,
            code: $data['code'],
            name: $data['name'],
            nameUr: $data['name_ur'] ?? null,
            address: $data['address'] ?? null,
            city: $data['city'] ?? null,
            phone: $data['phone'] ?? null,
            wings: ['combined'],
        );

        return back()->with('toast', __('organization::screens.branches.saved'));
    }

    public function edit(Branch $branch): View
    {
        Gate::authorize('organization.branch.update');

        return view('organization::app.branches.edit', [
            'branch' => $branch,
        ]);
    }

    public function update(Request $request, Branch $branch, UpdateBranch $action): RedirectResponse
    {
        Gate::authorize('organization.branch.update');

        $data = $request->validate([
            'code' => ['required', 'string', 'max:20'],
            'name' => ['required', 'string', 'max:200'],
            'name_ur' => ['nullable', 'string', 'max:200'],
            'address' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'geofence_radius_m' => ['nullable', 'integer', 'min:1', 'max:5000'],
        ]);

        $action->execute(
            branch: $branch,
            code: $data['code'],
            name: $data['name'],
            nameUr: $data['name_ur'] ?? null,
            address: $data['address'] ?? null,
            city: $data['city'] ?? null,
            phone: $data['phone'] ?? null,
            latitude: isset($data['latitude']) ? (string) $data['latitude'] : null,
            longitude: isset($data['longitude']) ? (string) $data['longitude'] : null,
            geofenceRadiusM: isset($data['geofence_radius_m']) ? (int) $data['geofence_radius_m'] : null,
        );

        return back()->with('toast', __('organization::screens.branches.saved'));
    }

    public function deactivate(Branch $branch): View
    {
        Gate::authorize('organization.branch.manage');

        return view('organization::app.branches.deactivate', [
            'branch' => $branch,
        ]);
    }

    public function destroy(Request $request, Branch $branch, DeactivateBranch $action): RedirectResponse
    {
        Gate::authorize('organization.branch.manage');

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:500'],
            'confirmation' => ['required', 'in:'.$branch->code],
        ]);

        $action->execute($branch, $data['reason']);

        return redirect()
            ->route('app.organization.branches.index')
            ->with('toast', __('organization::screens.branches.deactivated'));
    }
}
