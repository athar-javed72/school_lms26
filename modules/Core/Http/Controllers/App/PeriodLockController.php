<?php

declare(strict_types=1);

namespace Modules\Core\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Approval\Actions\SubmitApprovalRequest;
use Modules\Core\Actions\LockPeriod;
use Modules\Core\Enums\PeriodLockModule;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Models\PeriodLock;
use Modules\Core\Support\Period\PeriodOpenItemRegistry;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Models\User;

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

    public function unlockRequest(Request $request, SubmitApprovalRequest $submit): RedirectResponse
    {
        $this->authorize('lock', PeriodLock::class);

        $data = $request->validate([
            'period_lock_uuid' => ['required', 'string'],
            'duration_days' => ['required', 'integer', 'min:1', 'max:14'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        /** @var PeriodLock $lock */
        $lock = PeriodLock::query()->where('uuid', $data['period_lock_uuid'])->firstOrFail();

        /** @var User $user */
        $user = $request->user();
        $branchId = $lock->branch_id ?? Tenancy::current()->activeBranchId;

        try {
            $approval = $submit->execute(
                requester: $user,
                requestType: 'period_unlock',
                payload: [
                    'module' => $lock->module->value,
                    'period_lock_uuid' => $lock->uuid,
                    'period_start' => $lock->period_start->toDateString(),
                    'period_end' => $lock->period_end->toDateString(),
                    'duration_days' => (int) $data['duration_days'],
                    'reason' => (string) $data['reason'],
                ],
                title: __('core::screens.period_locks.unlock_title', [
                    'module' => $lock->module->label(),
                ]),
                description: (string) $data['reason'],
                branchId: is_numeric($branchId) ? (int) $branchId : null,
                subjectType: 'period_lock',
                subjectId: (int) $lock->id,
                subjectVersion: $lock->updated_at?->format('Y-m-d H:i:s'),
            );
        } catch (DomainRuleViolation $exception) {
            return back()->withInput()->with('toast', $exception->translatedMessage());
        }

        return redirect()
            ->route('app.approval.requests.show', $approval->uuid)
            ->with('toast', __('core::screens.period_locks.unlock_submitted'));
    }
}
