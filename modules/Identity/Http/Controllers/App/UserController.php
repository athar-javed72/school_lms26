<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Modules\Identity\Actions\CreateStaffUser;
use Modules\Identity\Actions\UpdateUser;
use Modules\Identity\Http\Requests\App\IndexUserRequest;
use Modules\Identity\Http\Requests\App\StoreStaffUserRequest;
use Modules\Identity\Http\Requests\App\UpdateStaffUserRequest;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;
use Modules\Identity\Queries\UserListQuery;
use Modules\Organization\Models\Branch;

final class UserController extends Controller
{
    public function index(IndexUserRequest $request, UserListQuery $query): View
    {
        $users = $query->paginate($request->validated());

        return view('identity::app.users.index', [
            'users' => $users,
            'filters' => $request->validated(),
            'roles' => Role::query()->orderBy('name')->get(),
            'branches' => Branch::query()->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', User::class);

        return view('identity::app.users.create', [
            'branches' => Branch::query()->orderBy('name')->get(),
        ]);
    }

    public function store(StoreStaffUserRequest $request, CreateStaffUser $action): RedirectResponse
    {
        $data = $request->validated();

        $user = $action->execute(
            name: $data['name'],
            locale: $data['locale'],
            nameUr: $data['name_ur'] ?? null,
            email: $data['email'] ?? null,
            mobile: $data['mobile'] ?? null,
            username: $data['username'] ?? null,
            preferredBranchId: isset($data['preferred_branch_id']) ? (int) $data['preferred_branch_id'] : null,
            mustChangePassword: (bool) ($data['send_invite'] ?? true),
        );

        return redirect()
            ->route('app.identity.users.show', $user)
            ->with('toast', __('identity::screens.users.created'));
    }

    public function show(User $user): View
    {
        $this->authorize('view', $user);

        $user->load([
            'roleAssignments.role',
            'permissionOverrides.permission',
            'preferredBranch',
        ]);

        return view('identity::app.users.show', [
            'user' => $user,
            'tab' => request()->query('tab', 'assignments'),
        ]);
    }

    public function edit(User $user): View
    {
        $this->authorize('update', $user);

        return view('identity::app.users.edit', [
            'user' => $user,
            'branches' => Branch::query()->orderBy('name')->get(),
        ]);
    }

    public function update(UpdateStaffUserRequest $request, User $user, UpdateUser $action): RedirectResponse
    {
        $data = $request->validated();

        $action->execute($user, $data, $data['reason'] ?? null);

        return redirect()
            ->route('app.identity.users.show', $user)
            ->with('toast', __('identity::screens.users.updated'));
    }
}
