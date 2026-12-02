<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\App;

use Illuminate\View\View;
use Modules\Identity\Models\User;
use Modules\Identity\Queries\EffectivePermissionsQuery;
use Modules\Organization\Models\Branch;

final class EffectivePermissionController extends Controller
{
    public function show(User $user, EffectivePermissionsQuery $query): View
    {
        $this->authorize('viewEffectivePermissions', $user);

        $branchId = request()->integer('branch_id') ?: null;

        $rows = $query->forUser($user, $branchId);
        $grouped = collect($rows)->groupBy('module');

        return view('identity::app.effective-permissions.show', [
            'user' => $user,
            'grouped' => $grouped,
            'branches' => Branch::query()->orderBy('name')->get(),
            'branchId' => $branchId,
        ]);
    }
}
