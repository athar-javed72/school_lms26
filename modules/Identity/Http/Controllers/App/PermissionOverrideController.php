<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\App;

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
        $userId = $request->validated('user_id') ?? null;

        $query = UserPermissionOverride::query()
            ->with(['permission', 'user', 'grantedByUser'])
            ->whereNull('revoked_at')
            ->orderByDesc('created_at');

        if (is_numeric($userId)) {
            $query->where('user_id', (int) $userId);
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
            'selectedUserId' => $userId,
        ]);
    }

    public function store(StorePermissionOverrideRequest $request, GrantPermissionOverride $action): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validated();

        $target = User::query()->findOrFail((int) $data['user_id']);
        $permission = Permission::query()->findOrFail((int) $data['permission_id']);

        $action->execute(
            actor: $actor,
            target: $target,
            permission: $permission,
            effect: PermissionOverrideEffect::from($data['effect']),
            scopeType: ScopeType::from($data['scope_type']),
            scopeId: isset($data['scope_id']) ? (int) $data['scope_id'] : null,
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
}
