<?php

declare(strict_types=1);

namespace Modules\Approval\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Approval\Actions\SubmitApprovalRequest;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Models\PeriodLock;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Models\User;

final class PeriodUnlockController extends Controller
{
    public function store(Request $request, SubmitApprovalRequest $submit): RedirectResponse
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

        $moduleLabel = $lock->module->label();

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
                    'module' => $moduleLabel,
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
