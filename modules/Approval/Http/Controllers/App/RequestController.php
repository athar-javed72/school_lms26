<?php

declare(strict_types=1);

namespace Modules\Approval\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Approval\Actions\DecideApprovalStep;
use Modules\Approval\Actions\ResubmitApprovalRequest;
use Modules\Approval\Actions\WithdrawApprovalRequest;
use Modules\Approval\Enums\ApprovalActionType;
use Modules\Approval\Http\Requests\DecideApprovalRequest;
use Modules\Approval\Models\ApprovalRequest;
use Modules\Approval\Services\ApprovalTypeRegistry;
use Modules\Approval\Services\AssigneeResolver;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Models\User;

final class RequestController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', ApprovalRequest::class);

        $query = ApprovalRequest::query()->with('requester')->orderByDesc('submitted_at');

        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }
        if ($request->filled('type')) {
            $query->where('request_type', (string) $request->query('type'));
        }

        return view('approval::app.requests.index', [
            'requests' => $query->paginate(25)->withQueryString(),
            'filters' => $request->only(['status', 'type']),
        ]);
    }

    public function my(Request $request): View
    {
        $this->authorize('viewOwn', ApprovalRequest::class);

        $user = $request->user();
        abort_unless($user !== null, 401);

        $requests = ApprovalRequest::query()
            ->where('requester_user_id', (int) $user->getAuthIdentifier())
            ->with('steps')
            ->orderByDesc('submitted_at')
            ->paginate(25);

        return view('approval::app.requests.my', [
            'requests' => $requests,
        ]);
    }

    public function show(
        string $request,
        ApprovalTypeRegistry $types,
        AssigneeResolver $assignees,
    ): View {
        /** @var ApprovalRequest $record */
        $record = ApprovalRequest::query()
            ->where('uuid', $request)
            ->with(['steps.assignees.user', 'actions.actor', 'actions.onBehalfOf', 'requester'])
            ->firstOrFail();

        $this->authorize('view', $record);

        $handler = $types->handler($record->request_type);
        $summary = $handler->summary($record);
        $actor = auth()->user();
        $sodRule = $actor instanceof User ? $assignees->isBlockedBySod($actor, $record) : null;

        return view('approval::app.requests.show', [
            'approvalRequest' => $record,
            'summary' => $summary,
            'sodRule' => $sodRule,
        ]);
    }

    public function decide(
        DecideApprovalRequest $httpRequest,
        string $request,
        DecideApprovalStep $action,
    ): RedirectResponse {
        /** @var ApprovalRequest $record */
        $record = ApprovalRequest::query()->where('uuid', $request)->firstOrFail();
        $this->authorize('view', $record);

        /** @var User $actor */
        $actor = $httpRequest->user();
        $decision = ApprovalActionType::from((string) $httpRequest->validated('decision'));

        try {
            $action->execute(
                $record,
                $actor,
                $decision,
                $httpRequest->validated('comment'),
            );
        } catch (DomainRuleViolation $e) {
            return back()->withInput()->with('toast', $e->translatedMessage());
        }

        return redirect()
            ->route('app.approval.requests.show', $record->uuid)
            ->with('toast', __('approval::screens.requests.decided'));
    }

    public function withdraw(
        Request $httpRequest,
        string $request,
        WithdrawApprovalRequest $action,
    ): RedirectResponse {
        /** @var ApprovalRequest $record */
        $record = ApprovalRequest::query()->where('uuid', $request)->firstOrFail();
        $this->authorize('withdraw', $record);

        /** @var User $actor */
        $actor = $httpRequest->user();

        try {
            $action->execute($record, $actor);
        } catch (DomainRuleViolation $e) {
            return back()->with('toast', $e->translatedMessage());
        }

        return redirect()
            ->route('app.approval.my_requests.index')
            ->with('toast', __('approval::screens.requests.withdrawn'));
    }

    public function resubmit(
        Request $httpRequest,
        string $request,
        ResubmitApprovalRequest $action,
    ): RedirectResponse {
        /** @var ApprovalRequest $record */
        $record = ApprovalRequest::query()->where('uuid', $request)->firstOrFail();
        $this->authorize('resubmit', $record);

        /** @var User $actor */
        $actor = $httpRequest->user();

        try {
            $action->execute($record, $actor);
        } catch (DomainRuleViolation $e) {
            return back()->with('toast', $e->translatedMessage());
        }

        return redirect()
            ->route('app.approval.requests.show', $record->uuid)
            ->with('toast', __('approval::screens.requests.resubmitted'));
    }
}
