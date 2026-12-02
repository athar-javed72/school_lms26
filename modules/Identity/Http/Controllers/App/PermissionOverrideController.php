<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\App;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Identity\Actions\GrantPermissionOverride;
use Modules\Identity\Actions\RevokePermissionOverride;
use Modules\Identity\Enums\PermissionOverrideEffect;
use Modules\Identity\Http\Requests\App\DestroyPermissionOverrideRequest;
use Modules\Identity\Http\Requests\App\IndexPermissionOverrideRequest;
use Modules\Identity\Http\Requests\App\StorePermissionOverrideRequest;
use Modules\Identity\Models\Permission;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserPermissionOverride;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Institution;

final class PermissionOverrideController extends Controller
{
    public function index(IndexPermissionOverrideRequest $request): View
    {
        $userUuid = $request->validated('user_uuid');

        $query = UserPermissionOverride::query()
            ->with(['permission', 'user', 'grantedByUser'])
            ->whereNull('revoked_at')
            ->orderByDesc('created_at');

        $selectedUserUuid = is_string($userUuid) && $userUuid !== '' ? $userUuid : null;
        if ($selectedUserUuid !== null) {
            $query->whereHas('user', static fn ($userQuery) => $userQuery->where('uuid', $selectedUserUuid));
        }

        return view('identity::app.permission-overrides.index', [
            'overrides' => $query->paginate(25)->withQueryString(),
            'users' => User::query()->whereNotNull('organization_id')->orderBy('name')->get(),
            'permissions' => Permission::query()->where('is_deprecated', false)->orderBy('key')->get(),
            'effects' => PermissionOverrideEffect::cases(),
            'scopeTypes' => ScopeType::cases(),
            'visibilities' => VisibilityLevel::cases(),
            'branches' => Branch::query()->orderBy('name')->get(),
            'institutions' => Institution::query()->orderBy('name')->get(),
            'selectedUserUuid' => $selectedUserUuid,
        ]);
    }

    public function store(StorePermissionOverrideRequest $request, GrantPermissionOverride $action): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validated();

        $target = User::query()->where('uuid', $data['user_uuid'])->firstOrFail();
        $permission = Permission::query()->findOrFail((int) $data['permission_id']);
        $scopeType = ScopeType::from($data['scope_type']);

        $action->execute(
            actor: $actor,
            target: $target,
            permission: $permission,
            effect: PermissionOverrideEffect::from($data['effect']),
            scopeType: $scopeType,
            scopeId: $this->resolveScopeId($scopeType, $data['scope_uuid'] ?? null),
            visibility: isset($data['visibility']) ? VisibilityLevel::from($data['visibility']) : null,
            reason: $data['reason'],
            expiresAt: $request->expiresAt(),
        );

        return back()->with('toast', __('identity::screens.permission_overrides.created'));
    }

    public function destroy(
        DestroyPermissionOverrideRequest $request,
        UserPermissionOverride $permission_override,
        RevokePermissionOverride $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $target = $permission_override->user;
        if (! $target instanceof User) {
            abort(404);
        }

        $action->execute($actor, $target, $permission_override, (string) $request->validated('reason'));

        return back()->with('toast', __('identity::screens.permission_overrides.revoked'));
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
