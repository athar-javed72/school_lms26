<?php

declare(strict_types=1);

namespace Modules\Organization\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Modules\Organization\Actions\CreateInstitution;
use Modules\Organization\Actions\UpdateInstitution;
use Modules\Organization\Enums\InstitutionCurriculum;
use Modules\Organization\Enums\InstitutionType;
use Modules\Organization\Models\Institution;

final class InstitutionController extends Controller
{
    public function index(): View
    {
        Gate::authorize('organization.institution.view');

        return view('organization::app.institutions.index', [
            'institutions' => Institution::query()->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, CreateInstitution $action): RedirectResponse
    {
        Gate::authorize('organization.institution.create');

        $data = $this->validated($request);
        $action->execute(
            name: $data['name'],
            nameUr: $data['name_ur'] ?? null,
            type: InstitutionType::from($data['type']),
            curriculum: InstitutionCurriculum::from($data['curriculum']),
            registrationNo: $data['registration_no'] ?? null,
            address: $data['address'] ?? null,
            phone: $data['phone'] ?? null,
            email: $data['email'] ?? null,
        );

        return back()->with('toast', __('organization::screens.institutions.saved'));
    }

    public function update(Request $request, Institution $institution, UpdateInstitution $action): RedirectResponse
    {
        Gate::authorize('organization.institution.update');

        $data = $this->validated($request);
        $action->execute(
            institution: $institution,
            name: $data['name'],
            nameUr: $data['name_ur'] ?? null,
            type: InstitutionType::from($data['type']),
            curriculum: InstitutionCurriculum::from($data['curriculum']),
            registrationNo: $data['registration_no'] ?? null,
        );

        return back()->with('toast', __('organization::screens.institutions.saved'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'name_ur' => ['nullable', 'string', 'max:200'],
            'type' => ['required', 'in:school,college,school_and_college'],
            'curriculum' => ['required', 'in:national,cambridge,dual'],
            'registration_no' => ['nullable', 'string', 'max:60'],
            'address' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
        ]);
    }
}
