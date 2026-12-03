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
use Modules\Identity\Queries\UserSessionListQuery;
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
            preferredBranchId: $this->resolvePreferredBranchId($data['preferred_branch_uuid'] ?? null),
            mustChangePassword: (bool) ($data['send_invite'] ?? true),
        );

        return redirect()
            ->route('app.identity.users.show', $user)
            ->with('toast', __('identity::screens.users.created'));
    }

    public function show(User $user, UserSessionListQuery $sessionQuery): View
    {
        $this->authorize('view', $user);

        $user->load([
            'roleAssignments.role',
            'permissionOverrides.permission',
            'preferredBranch',
        ]);

        $tab = request()->query('tab', 'assignments');
        $sessions = $tab === 'sessions'
            ? $sessionQuery->forUser((int) $user->id)
            : collect();

        return view('identity::app.users.show', [
            'user' => $user,
            'tab' => $tab,
            'sessions' => $sessions,
        ]);
    }

    public function edit(User $user): View
    {
        $this->authorize('update', $user);

        return view('identity::app.users.edit', [
            'user' => $user->loadMissing('preferredBranch'),
            'branches' => Branch::query()->orderBy('name')->get(),
        ]);
    }

    public function update(UpdateStaffUserRequest $request, User $user, UpdateUser $action): RedirectResponse
    {
        $data = $request->validated();

        if (array_key_exists('preferred_branch_uuid', $data)) {
            $data['preferred_branch_id'] = $this->resolvePreferredBranchId($data['preferred_branch_uuid']);
            unset($data['preferred_branch_uuid']);
        }

        $action->execute($user, $data, $data['reason'] ?? null);

        return redirect()
            ->route('app.identity.users.show', $user)
            ->with('toast', __('identity::screens.users.updated'));
    }

    private function resolvePreferredBranchId(mixed $branchUuid): ?int
    {
        if (! is_string($branchUuid) || $branchUuid === '') {
            return null;
        }

        $branchId = Branch::query()->where('uuid', $branchUuid)->value('id');

        return is_numeric($branchId) ? (int) $branchId : null;
    }
}
