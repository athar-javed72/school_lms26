<?php

declare(strict_types=1);

namespace Modules\Platform\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Modules\Core\Tenancy\TenantContext;
use Modules\Platform\Actions\ApproveSupportAccess;
use Modules\Platform\Actions\RejectSupportAccess;
use Modules\Platform\Actions\RevokeSupportAccess;
use Modules\Platform\Http\Controllers\Controller;
use Modules\Platform\Models\SupportAccessGrant;

final class SupportGrantController extends Controller
{
    public function index(TenantContext $context): View
    {
        Gate::authorize('platform.support_access.approve');

        $grants = SupportAccessGrant::query()
            ->where('organization_id', $context->requireOrganization())
            ->latest('id')
            ->get();

        return view('platform::app.support.index', [
            'grants' => $grants,
        ]);
    }

    public function approve(string $grant, ApproveSupportAccess $action, TenantContext $context): RedirectResponse
    {
        Gate::authorize('platform.support_access.approve');

        $model = $this->resolve($grant, $context);
        $action->execute($model, $this->actorId());

        return back()->with('toast', __('platform::screens.support.approved'));
    }

    public function reject(Request $request, string $grant, RejectSupportAccess $action, TenantContext $context): RedirectResponse
    {
        Gate::authorize('platform.support_access.reject');

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ]);

        $action->execute($this->resolve($grant, $context), $data['reason']);

        return back()->with('toast', __('platform::screens.support.rejected'));
    }

    public function revoke(Request $request, string $grant, RevokeSupportAccess $action, TenantContext $context): RedirectResponse
    {
        Gate::authorize('platform.support_access.approve');

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ]);

        $action->execute($this->resolve($grant, $context), $data['reason']);

        return back()->with('toast', __('platform::screens.support.revoked'));
    }

    private function resolve(string $uuid, TenantContext $context): SupportAccessGrant
    {
        return SupportAccessGrant::query()
            ->where('organization_id', $context->requireOrganization())
            ->where('uuid', $uuid)
            ->firstOrFail();
    }
}
