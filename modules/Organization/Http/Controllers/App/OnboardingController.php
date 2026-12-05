<?php

declare(strict_types=1);

namespace Modules\Organization\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Modules\Organization\Actions\ApplySingleSchoolSetup;
use Modules\Organization\Actions\SaveShift;
use Modules\Organization\Actions\UpdateOrganizationProfile;
use Modules\Organization\Enums\InstitutionCurriculum;
use Modules\Organization\Enums\InstitutionType;
use Modules\Organization\Models\Branch;
use Modules\Organization\Support\OnboardingStepRegistry;

final class OnboardingController extends Controller
{
    public function show(OnboardingStepRegistry $registry): View
    {
        Gate::authorize('organization.onboarding.manage');

        return view('organization::app.onboarding.show', [
            'organization' => $this->organization(),
            'steps' => $registry->steps(),
            'branches' => Branch::query()->orderBy('name')->get(),
        ]);
    }

    public function profile(Request $request, UpdateOrganizationProfile $action, OnboardingStepRegistry $registry): RedirectResponse
    {
        Gate::authorize('organization.onboarding.manage');

        $data = $request->validate([
            'legal_name' => ['required', 'string', 'max:200'],
            'display_name' => ['required', 'string', 'max:200'],
            'display_name_ur' => ['nullable', 'string', 'max:200'],
            'address' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'timezone' => ['required', 'string', 'max:64'],
            'currency' => ['required', 'string', 'size:3'],
            'default_locale' => ['required', 'in:en,ur'],
            'fiscal_year_start_month' => ['required', 'integer', 'between:1,12'],
        ]);

        $action->execute($this->organization(), $data, __('organization::screens.onboarding.profile_reason'));
        $registry->complete('profile', $this->actorId());

        return redirect()->route('app.organization.onboarding.show');
    }

    public function singleSchool(Request $request, ApplySingleSchoolSetup $action): RedirectResponse
    {
        Gate::authorize('organization.onboarding.manage');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'type' => ['required', 'in:school,college,school_and_college'],
            'curriculum' => ['required', 'in:national,cambridge,dual'],
        ]);

        $action->execute(
            organization: $this->organization(),
            userId: $this->actorId(),
            name: $data['name'],
            type: InstitutionType::from($data['type']),
            curriculum: InstitutionCurriculum::from($data['curriculum']),
        );

        return redirect()->route('app.organization.onboarding.show');
    }

    public function shift(Request $request, SaveShift $action, OnboardingStepRegistry $registry): RedirectResponse
    {
        Gate::authorize('organization.onboarding.manage');

        $data = $request->validate([
            'branch_uuid' => ['required', 'string'],
            'name' => ['required', 'string', 'max:120'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i'],
            'working_days' => ['required', 'array', 'min:1'],
            'working_days.*' => ['in:mon,tue,wed,thu,fri,sat,sun'],
        ]);

        $branch = Branch::query()->where('uuid', $data['branch_uuid'])->firstOrFail();

        $action->execute(
            shift: null,
            branch: $branch,
            name: $data['name'],
            nameUr: null,
            startsAt: $data['starts_at'],
            endsAt: $data['ends_at'],
            workingDays: $data['working_days'],
            isDefault: true,
        );

        $registry->complete('shifts', $this->actorId());

        return redirect()->route('app.organization.onboarding.show');
    }
}
