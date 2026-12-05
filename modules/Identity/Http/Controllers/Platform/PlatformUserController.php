<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\Platform;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Modules\Identity\Actions\SavePlatformUser;
use Modules\Identity\Models\PlatformUserRole;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;

final class PlatformUserController
{
    public function index(): View
    {
        Gate::authorize('platform.organization.manage');
        $this->abortUnlessSuperAdmin();

        $users = User::query()
            ->whereNull('organization_id')
            ->orderBy('name')
            ->get();

        $assignments = PlatformUserRole::query()
            ->whereNull('revoked_at')
            ->with('role')
            ->get()
            ->keyBy('user_id');

        return view('identity::platform.users.index', [
            'users' => $users,
            'assignments' => $assignments,
            'roles' => $this->roles(),
        ]);
    }

    public function store(Request $request, SavePlatformUser $action): RedirectResponse
    {
        Gate::authorize('platform.organization.manage');
        $this->abortUnlessSuperAdmin();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', 'in:'.implode(',', SavePlatformUser::ROLE_SLUGS)],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
            'user_uuid' => ['nullable', 'string'],
        ]);

        $existing = null;
        if (is_string($data['user_uuid'] ?? null) && $data['user_uuid'] !== '') {
            $existing = User::query()->where('uuid', $data['user_uuid'])->whereNull('organization_id')->firstOrFail();
        }

        $id = auth()->id();
        abort_unless(is_numeric($id), 403);

        $action->execute(
            user: $existing,
            actorId: (int) $id,
            name: $data['name'],
            email: $data['email'],
            roleSlug: $data['role'],
            reason: $data['reason'],
        );

        return redirect()
            ->route('platform.identity.platform_users.index')
            ->with('toast', __('identity::screens.platform_users.saved'));
    }

    private function abortUnlessSuperAdmin(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $this->isSuperAdmin($user), 403);
    }

    private function isSuperAdmin(User $user): bool
    {
        $roleId = Role::query()->where('slug', 'platform_super_admin')->value('id');

        if (! is_numeric($roleId)) {
            return false;
        }

        return PlatformUserRole::query()
            ->where('user_id', $user->id)
            ->where('role_id', (int) $roleId)
            ->whereNull('revoked_at')
            ->exists();
    }

    /**
     * @return list<Role>
     */
    private function roles(): array
    {
        return Role::query()
            ->whereIn('slug', SavePlatformUser::ROLE_SLUGS)
            ->orderBy('name')
            ->get()
            ->all();
    }
}
