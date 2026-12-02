<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Modules\Core\Enums\Portal;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Identity\Actions\CreateCustomRole;
use Modules\Identity\Actions\DeleteRole;
use Modules\Identity\Actions\UpdateRolePermissions;
use Modules\Identity\Http\Requests\App\StoreRoleRequest;
use Modules\Identity\Http\Requests\App\UpdateRolePermissionsRequest;
use Modules\Identity\Models\Role;
use Modules\Identity\Queries\RolePermissionMatrixQuery;

final class RoleController extends Controller
{
    public function index(): View
    {
        $this->authorize('viewAny', Role::class);

        $roles = Role::query()
            ->withCount(['userAssignments as active_assignments_count' => static function ($query): void {
                $query->whereNull('ends_on');
            }])
            ->orderBy('name')
            ->get();

        return view('identity::app.roles.index', ['roles' => $roles]);
    }

    public function create(): View
    {
        $this->authorize('create', Role::class);

        $templates = Role::query()
            ->whereNotNull('template_slug')
            ->orderBy('name')
            ->get();

        return view('identity::app.roles.create', [
            'templates' => $templates,
            'portals' => Portal::cases(),
            'visibilities' => VisibilityLevel::cases(),
        ]);
    }

    public function store(StoreRoleRequest $request, CreateCustomRole $action): RedirectResponse
    {
        $data = $request->validated();
        $template = isset($data['template_role_uuid']) && is_string($data['template_role_uuid']) && $data['template_role_uuid'] !== ''
            ? Role::query()->where('uuid', $data['template_role_uuid'])->first()
            : null;

        $role = $action->execute(
            name: $data['name'],
            nameUr: $data['name_ur'] ?? null,
            template: $template,
            description: $data['description'] ?? null,
            portal: Portal::from($data['portal']),
            defaultVisibility: VisibilityLevel::from($data['default_visibility']),
        );

        return redirect()
            ->route('app.identity.roles.edit', $role)
            ->with('toast', __('identity::screens.roles.created'));
    }

    public function edit(Role $role, RolePermissionMatrixQuery $matrixQuery): View
    {
        $this->authorize('update', $role);

        return view('identity::app.roles.edit', [
            'role' => $role,
            'matrix' => $matrixQuery->forRole($role),
        ]);
    }

    public function update(UpdateRolePermissionsRequest $request, Role $role, UpdateRolePermissions $action): RedirectResponse
    {
        $action->execute($role, $request->permissionMap(), (string) $request->validated('reason'));

        return redirect()
            ->route('app.identity.roles.edit', $role)
            ->with('toast', __('identity::screens.roles.updated'));
    }

    public function destroy(Role $role, DeleteRole $action): RedirectResponse
    {
        $this->authorize('delete', $role);

        $action->execute($role);

        return redirect()
            ->route('app.identity.roles.index')
            ->with('toast', __('identity::screens.roles.deleted'));
    }
}
