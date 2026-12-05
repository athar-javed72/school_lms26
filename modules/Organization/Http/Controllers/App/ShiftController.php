<?php

declare(strict_types=1);

namespace Modules\Organization\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Modules\Organization\Actions\SaveShift;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Shift;
use Modules\Organization\Support\OnboardingStepRegistry;

final class ShiftController extends Controller
{
    public function index(): View
    {
        Gate::authorize('organization.shift.view');

        return view('organization::app.shifts.index', [
            'shifts' => Shift::query()->orderBy('name')->get(),
            'branches' => Branch::query()->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, SaveShift $action, OnboardingStepRegistry $onboarding): RedirectResponse
    {
        Gate::authorize('organization.shift.create');
        $this->save($request, $action, null);
        $onboarding->complete('shifts', $this->actorId());

        return back()->with('toast', __('organization::screens.shifts.saved'));
    }

    public function update(Request $request, Shift $shift, SaveShift $action): RedirectResponse
    {
        Gate::authorize('organization.shift.update');
        $this->save($request, $action, $shift);

        return back()->with('toast', __('organization::screens.shifts.saved'));
    }

    private function save(Request $request, SaveShift $action, ?Shift $shift): void
    {
        $data = $request->validate([
            'branch_uuid' => ['required', 'string'],
            'name' => ['required', 'string', 'max:120'],
            'name_ur' => ['nullable', 'string', 'max:120'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i'],
            'working_days' => ['required', 'array', 'min:1'],
            'working_days.*' => ['in:mon,tue,wed,thu,fri,sat,sun'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        $branch = Branch::query()->where('uuid', $data['branch_uuid'])->firstOrFail();

        $action->execute(
            shift: $shift,
            branch: $branch,
            name: $data['name'],
            nameUr: $data['name_ur'] ?? null,
            startsAt: $data['starts_at'],
            endsAt: $data['ends_at'],
            workingDays: $data['working_days'],
            isDefault: (bool) ($data['is_default'] ?? false),
        );
    }
}
