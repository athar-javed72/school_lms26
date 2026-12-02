<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\App;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Identity\Actions\AssignRole;
use Modules\Identity\Actions\RevokeRole;
use Modules\Identity\Http\Requests\App\CreateRoleAssignmentRequest;
use Modules\Identity\Http\Requests\App\RevokeRoleAssignmentRequest;
use Modules\Identity\Http\Requests\App\StoreRoleAssignmentRequest;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserRoleAssignment;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Institution;

final class RoleAssignmentController extends Controller
{
    public function create(CreateRoleAssignmentRequest $request): View
    {
        $preselectedUser = null;
        $userUuid = request()->query('user');
        if (is_string($userUuid) && $userUuid !== '') {
            $preselectedUser = User::query()->where('uuid', $userUuid)->first();
        }

        return view('identity::app.role-assignments.create', [
            'users' => User::query()->whereNotNull('organization_id')->orderBy('name')->get(),
            'roles' => Role::query()->orderBy('name')->get(),
            'branches' => Branch::query()->orderBy('name')->get(),
            'institutions' => Institution::query()->orderBy('name')->get(),
            'scopeTypes' => ScopeType::cases(),
            'visibilities' => VisibilityLevel::cases(),
            'preselectedUser' => $preselectedUser,
        ]);
    }

    public function store(StoreRoleAssignmentRequest $request, AssignRole $action): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validated();

        $routeUser = $request->route('user');
        $target = $routeUser instanceof User
            ? $routeUser
            : User::query()->where('uuid', $data['user_uuid'])->firstOrFail();
        $role = Role::query()->where('uuid', $data['role_uuid'])->firstOrFail();
        $scopeType = ScopeType::from($data['scope_type']);

        $action->execute(
            actor: $actor,
            target: $target,
            role: $role,
            scopeType: $scopeType,
            scopeId: $this->resolveScopeId($scopeType, $data['scope_uuid'] ?? null),
            visibility: isset($data['visibility']) ? VisibilityLevel::from($data['visibility']) : null,
            startsOn: $request->startsOn(),
            endsOn: $request->endsOn(),
            reason: $data['reason'] ?? null,
        );

        return redirect()
            ->route('app.identity.users.show', ['user' => $target, 'tab' => 'assignments'])
            ->with('toast', __('identity::screens.role_assignments.created'));
    }

    public function destroy(RevokeRoleAssignmentRequest $request, UserRoleAssignment $role_assignment, RevokeRole $action): RedirectResponse
    {
        $target = $role_assignment->user;
        if (! $target instanceof User) {
            abort(404);
        }

        $action->execute($target, $role_assignment, (string) $request->validated('reason'));

        return redirect()
            ->route('app.identity.users.show', ['user' => $target, 'tab' => 'assignments'])
            ->with('toast', __('identity::screens.role_assignments.revoked'));
    }

    private function resolveScopeId(ScopeType $scopeType, mixed $scopeUuid): ?int
    {
        if (! is_string($scopeUuid) || $scopeUuid === '') {
            return null;
        }

        return match ($scopeType) {
            ScopeType::Branch => $this->idForUuid(Branch::query(), $scopeUuid),
            ScopeType::Institution => $this->idForUuid(Institution::query(), $scopeUuid),
            ScopeType::Organization => null,
        };
    }

    /**
     * @param  Builder<*>  $query
     */
    private function idForUuid(Builder $query, string $uuid): ?int
    {
        $id = $query->where('uuid', $uuid)->value('id');

        return is_numeric($id) ? (int) $id : null;
    }
}
