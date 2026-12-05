<?php

declare(strict_types=1);

namespace Modules\Platform\Http\Controllers\Platform;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Modules\Organization\Models\Organization;
use Modules\Platform\Actions\RequestSupportAccess;
use Modules\Platform\Actions\StartImpersonation;
use Modules\Platform\Http\Controllers\Controller;
use Modules\Platform\Models\SupportAccessGrant;

final class SupportAccessController extends Controller
{
    public function index(): View
    {
        Gate::authorize('platform.support_access.view');

        return view('platform::platform.support.index', [
            'grants' => SupportAccessGrant::query()->latest('id')->paginate(25),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('platform.support_access.create');

        return view('platform::platform.support.create', [
            'organizations' => Organization::query()->orderBy('display_name')->limit(200)->get(),
        ]);
    }

    public function store(Request $request, RequestSupportAccess $action): RedirectResponse
    {
        Gate::authorize('platform.support_access.create');

        $data = $request->validate([
            'organization_uuid' => ['required', 'string'],
            'target_email' => ['required', 'email', 'max:255'],
            'duration_hours' => ['required', 'integer', 'min:1', 'max:8'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ]);

        $organization = Organization::query()->where('uuid', $data['organization_uuid'])->firstOrFail();

        $action->execute(
            organizationId: (int) $organization->id,
            requesterId: $this->actorId(),
            targetEmail: $data['target_email'],
            durationHours: (int) $data['duration_hours'],
            reason: $data['reason'],
        );

        return redirect()
            ->route('platform.platform.support_access.index')
            ->with('toast', __('platform::screens.support.requested'));
    }

    public function impersonate(): View
    {
        Gate::authorize('platform.support_access.impersonate');

        return view('platform::platform.support.impersonate', [
            'grants' => SupportAccessGrant::query()->latest('id')->limit(50)->get(),
        ]);
    }

    public function start(SupportAccessGrant $grant, StartImpersonation $action): RedirectResponse
    {
        Gate::authorize('platform.support_access.impersonate');

        $url = $action->execute($grant, $this->actorId());

        return redirect()->away($url);
    }
}
