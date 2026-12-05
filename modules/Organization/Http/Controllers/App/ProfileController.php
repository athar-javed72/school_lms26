<?php

declare(strict_types=1);

namespace Modules\Organization\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Modules\Organization\Actions\UpdateOrganizationProfile;
use Modules\Organization\Enums\BranchStatus;
use Modules\Organization\Models\Branch;
use Modules\Organization\Support\OnboardingStepRegistry;

final class ProfileController extends Controller
{
    public function show(): View
    {
        Gate::authorize('organization.profile.view');

        $organization = $this->organization();
        $headOffice = Branch::query()
            ->where('status', BranchStatus::Active->value)
            ->orderBy('id')
            ->first();

        return view('organization::app.profile.show', [
            'organization' => $organization,
            'headOffice' => $headOffice,
        ]);
    }

    public function update(Request $request, UpdateOrganizationProfile $action, OnboardingStepRegistry $onboarding): RedirectResponse
    {
        Gate::authorize('organization.profile.update');

        $data = $request->validate([
            'legal_name' => ['required', 'string', 'max:200'],
            'display_name' => ['required', 'string', 'max:200'],
            'display_name_ur' => ['nullable', 'string', 'max:200'],
            'ntn' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'timezone' => ['required', 'string', 'max:64'],
            'currency' => ['required', 'string', 'size:3'],
            'default_locale' => ['required', 'in:en,ur'],
            'fiscal_year_start_month' => ['required', 'integer', 'between:1,12'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $reason = $data['reason'] ?? null;
        unset($data['reason']);

        $action->execute($this->organization(), $data, $reason);
        $onboarding->complete('profile', $this->actorId());

        return back()->with('toast', __('organization::screens.profile.saved'));
    }
}
