<?php

declare(strict_types=1);

namespace Modules\Core\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Core\Actions\LockPeriod;
use Modules\Core\Enums\PeriodLockModule;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Models\PeriodLock;
use Modules\Core\Support\Period\PeriodOpenItemRegistry;
use Modules\Core\Tenancy\Tenancy;

final class PeriodLockController extends Controller
{
    public function index(PeriodOpenItemRegistry $openItems): View
    {
        $this->authorize('viewAny', PeriodLock::class);

        return view('core::app.period-locks.index', [
            'locks' => PeriodLock::query()->orderByDesc('period_start')->paginate(25),
            'modules' => PeriodLockModule::cases(),
            'openItems' => $openItems,
        ]);
    }

    public function store(Request $request, LockPeriod $action): RedirectResponse
    {
        $this->authorize('lock', PeriodLock::class);

        $data = $request->validate([
            'module' => ['required', 'string', 'max:32'],
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $branchId = Tenancy::current()->activeBranchId;

        try {
            $action->execute(
                module: (string) $data['module'],
                branchId: is_numeric($branchId) ? (int) $branchId : null,
                periodStart: (string) $data['period_start'],
                periodEnd: (string) $data['period_end'],
                userId: (int) $request->user()?->getAuthIdentifier(),
                reason: isset($data['reason']) && $data['reason'] !== '' ? (string) $data['reason'] : null,
            );
        } catch (DomainRuleViolation $exception) {
            return back()->withInput()->with('toast', $exception->translatedMessage());
        }

        return redirect()
            ->route('app.core.period_locks.index')
            ->with('toast', __('core::screens.period_locks.locked'));
    }
}
