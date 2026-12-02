<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Modules\Identity\Actions\ResetRoleToTemplate;
use Modules\Identity\Http\Requests\App\ResetRoleRequest;
use Modules\Identity\Models\Role;

final class RoleResetController extends Controller
{
    public function __invoke(ResetRoleRequest $request, Role $role, ResetRoleToTemplate $action): RedirectResponse
    {
        $action->execute($role, (string) $request->validated('reason'));

        return redirect()
            ->route('app.identity.roles.edit', $role)
            ->with('toast', __('identity::screens.roles.reset_success'));
    }
}
