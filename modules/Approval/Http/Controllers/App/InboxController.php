<?php

declare(strict_types=1);

namespace Modules\Approval\Http\Controllers\App;

use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Approval\Enums\ApprovalAssigneeStatus;
use Modules\Approval\Enums\ApprovalStepStatus;
use Modules\Approval\Models\ApprovalRequest;
use Modules\Approval\Models\ApprovalStepAssignee;
use Modules\Approval\Services\DelegationLookup;
use Modules\Core\Tenancy\Tenancy;

final class InboxController extends Controller
{
    public function index(Request $request, DelegationLookup $delegations): View
    {
        $this->authorize('accessInbox', ApprovalRequest::class);

        $user = $request->user();
        abort_unless($user !== null, 401);

        $tab = (string) $request->query('tab', 'waiting');
        $userId = (int) $user->getAuthIdentifier();

        $query = ApprovalRequest::query()->with(['requester', 'steps.assignees']);

        if ($tab === 'waiting') {
            $query->whereHas('steps', static function ($q) use ($userId): void {
                $q->where('status', ApprovalStepStatus::Pending->value)
                    ->whereHas('assignees', static function ($aq) use ($userId): void {
                        $aq->where('user_id', $userId)
                            ->where('status', ApprovalAssigneeStatus::Pending->value);
                    });
            });
        } elseif ($tab === 'delegated') {
            $active = $delegations->activeForDelegate($userId);
            $delegatorIds = $active->pluck('delegator_user_id')->all();
            $query->whereHas('steps', static function ($q) use ($userId, $delegatorIds): void {
                $q->where('status', ApprovalStepStatus::Pending->value)
                    ->whereHas('assignees', static function ($aq) use ($userId, $delegatorIds): void {
                        $aq->where(static function ($inner) use ($userId, $delegatorIds): void {
                            $inner->where('user_id', $userId)->whereNotNull('via_delegation_id');
                            if ($delegatorIds !== []) {
                                $inner->orWhereIn('user_id', $delegatorIds);
                            }
                        })->where('status', ApprovalAssigneeStatus::Pending->value);
                    });
            });
        } else {
            // done by me
            $actedRequestIds = ApprovalStepAssignee::query()
                ->where('user_id', $userId)
                ->where('status', ApprovalAssigneeStatus::Acted->value)
                ->with('step')
                ->get()
                ->pluck('step.approval_request_id')
                ->filter()
                ->unique()
                ->values()
                ->all();

            $query->whereIn('id', $actedRequestIds === [] ? [0] : $actedRequestIds);
        }

        if ($request->filled('type')) {
            $query->where('request_type', (string) $request->query('type'));
        }
        if ($request->filled('branch')) {
            $query->where('branch_id', (int) $request->query('branch'));
        }
        if ($request->query('age') === 'stale') {
            $hours = 24;
            $query->where('submitted_at', '<=', now()->subHours($hours));
        }

        $branchId = Tenancy::current()->activeBranchId;

        return view('approval::app.inbox.index', [
            'requests' => $query->orderByDesc('submitted_at')->paginate(25)->withQueryString(),
            'tab' => $tab,
            'filters' => $request->only(['type', 'branch', 'age']),
            'activeBranchId' => $branchId,
        ]);
    }
}
