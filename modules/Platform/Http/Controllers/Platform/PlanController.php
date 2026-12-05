<?php

declare(strict_types=1);

namespace Modules\Platform\Http\Controllers\Platform;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Modules\Platform\Actions\UpdatePlan;
use Modules\Platform\Http\Controllers\Controller;
use Modules\Platform\Models\Plan;

final class PlanController extends Controller
{
    public function index(): View
    {
        Gate::authorize('platform.plan.view');

        return view('platform::platform.plans.index', [
            'plans' => Plan::query()->with('modules')->orderBy('name')->get(),
        ]);
    }

    public function edit(Plan $plan): View
    {
        Gate::authorize('platform.plan.update');

        return view('platform::platform.plans.edit', [
            'plan' => $plan->load('modules'),
            'modules' => $this->modules(),
        ]);
    }

    public function update(Request $request, Plan $plan, UpdatePlan $action): RedirectResponse
    {
        Gate::authorize('platform.plan.update');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'max_active_students' => ['nullable', 'integer', 'min:1'],
            'max_branches' => ['nullable', 'integer', 'min:1'],
            'storage_gb' => ['nullable', 'integer', 'min:1'],
            'sms_credits_monthly' => ['nullable', 'integer', 'min:0'],
            'is_public' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
            'modules' => ['nullable', 'array'],
            'modules.*' => ['string', 'max:40'],
        ]);

        $action->execute(
            plan: $plan,
            name: $data['name'],
            description: $data['description'] ?? null,
            maxActiveStudents: isset($data['max_active_students']) ? (int) $data['max_active_students'] : null,
            maxBranches: isset($data['max_branches']) ? (int) $data['max_branches'] : null,
            storageGb: isset($data['storage_gb']) ? (int) $data['storage_gb'] : null,
            smsCreditsMonthly: isset($data['sms_credits_monthly']) ? (int) $data['sms_credits_monthly'] : null,
            isPublic: (bool) $data['is_public'],
            isActive: (bool) $data['is_active'],
            moduleKeys: array_values(array_filter($data['modules'] ?? [], 'is_string')),
        );

        return redirect()
            ->route('platform.platform.plans.edit', $plan)
            ->with('toast', __('platform::screens.plans.saved'));
    }

    /**
     * @return list<string>
     */
    private function modules(): array
    {
        /** @var array<string, mixed> $manifest */
        $manifest = config('modules', []);
        $keys = array_keys($manifest);
        sort($keys);

        return $keys;
    }
}
