<?php

declare(strict_types=1);

namespace Modules\Platform\Http\Controllers\Platform;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Modules\Platform\Http\Controllers\Controller;
use Modules\Platform\Services\SystemHealthReader;

final class HealthController extends Controller
{
    public function show(SystemHealthReader $health): View
    {
        Gate::authorize('platform.organization.view');

        return view('platform::platform.health.show', $health->snapshot());
    }

    public function retry(string $uuid): RedirectResponse
    {
        Gate::authorize('platform.organization.manage');

        Artisan::call('queue:retry', ['id' => [$uuid]]);

        return back()->with('toast', __('platform::screens.health.retried'));
    }

    public function discard(string $uuid): RedirectResponse
    {
        Gate::authorize('platform.organization.manage');

        Artisan::call('queue:forget', ['id' => $uuid]);

        return back()->with('toast', __('platform::screens.health.discarded'));
    }
}
