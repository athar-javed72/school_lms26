<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Modules\Core\Http\Middleware\SetBranchContext;
use Modules\Identity\Http\Requests\App\SwitchContextRequest;
use Modules\Organization\Models\Branch;

final class ContextSwitchController extends Controller
{
    public function __invoke(SwitchContextRequest $request): RedirectResponse
    {
        $request->session()->regenerate();

        if ($request->boolean('all_branches')) {
            $request->session()->put(SetBranchContext::SESSION_ALL_BRANCHES, true);
            $request->session()->forget(SetBranchContext::SESSION_ACTIVE_BRANCH);

            return back();
        }

        $request->session()->forget(SetBranchContext::SESSION_ALL_BRANCHES);

        $branchUuid = $request->validated('active_branch_uuid');
        if (is_string($branchUuid) && $branchUuid !== '') {
            $branchId = Branch::query()->where('uuid', $branchUuid)->value('id');
            if (is_numeric($branchId)) {
                $request->session()->put(SetBranchContext::SESSION_ACTIVE_BRANCH, (int) $branchId);
            }
        }

        return back();
    }
}
