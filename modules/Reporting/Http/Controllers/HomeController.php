<?php

declare(strict_types=1);

namespace Modules\Reporting\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Modules\Core\Contracts\Authorization\PermissionChecker;
use Modules\Core\Contracts\Dashboard\DashboardWidgetRegistry;
use Modules\Identity\Contracts\UserPreferenceStore;
use Modules\Identity\Models\User;
use Modules\Reporting\Services\DashboardComposer;

final class HomeController extends Controller
{
    use AuthorizesRequests;

    public function show(Request $request, DashboardComposer $composer): View
    {
        $user = $request->user();
        abort_if(! $user instanceof User, 403);
        $this->authorize('viewSelf', $user);

        $portal = $this->portal($request);

        return view('reporting::home', $composer->compose($portal, $user));
    }

    public function widget(Request $request, string $key, DashboardWidgetRegistry $registry, PermissionChecker $permissions): JsonResponse
    {
        $user = $request->user();
        abort_if(! $user instanceof User, 403);
        $this->authorize('viewSelf', $user);

        $widget = $registry->find($key);
        abort_if($widget === null, 404);

        $permission = $widget->permission();
        if ($permission !== null && ! $permissions->can($user, $permission)) {
            abort(403);
        }

        return response()->json($widget->payload());
    }

    public function viewAs(Request $request, UserPreferenceStore $preferences): RedirectResponse
    {
        $user = $request->user();
        abort_if(! $user instanceof User, 403);
        $this->authorize('viewSelf', $user);

        $data = $request->validate([
            'dashboard_role' => ['required', 'string', 'max:40'],
        ]);

        $preferences->put($user, 'dashboard_role', $data['dashboard_role']);

        return back();
    }

    private function portal(Request $request): string
    {
        $name = (string) $request->route()?->getName();

        return match (true) {
            str_starts_with($name, 'platform.') => 'platform',
            str_starts_with($name, 'guardian.') => 'guardian',
            str_starts_with($name, 'student.') => 'student',
            default => 'app',
        };
    }
}
