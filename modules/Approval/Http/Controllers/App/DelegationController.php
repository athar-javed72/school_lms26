<?php

declare(strict_types=1);

namespace Modules\Approval\Http\Controllers\App;

use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Approval\Actions\DelegateApprovals;
use Modules\Approval\Actions\RevokeDelegation;
use Modules\Approval\Http\Requests\StoreDelegationRequest;
use Modules\Approval\Models\ApprovalDelegation;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Models\User;

final class DelegationController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', ApprovalDelegation::class);

        $user = $request->user();
        abort_unless($user !== null, 401);
        $userId = (int) $user->getAuthIdentifier();

        $canViewAll = $user->can('approval.delegation.view');

        $query = ApprovalDelegation::query()
            ->with(['delegator', 'delegate'])
            ->orderByDesc('starts_on');

        if (! $canViewAll) {
            $query->where(static function ($q) use ($userId): void {
                $q->where('delegator_user_id', $userId)
                    ->orWhere('delegate_user_id', $userId);
            });
        }

        return view('approval::app.delegations.index', [
            'delegations' => $query->paginate(25),
        ]);
    }

    public function store(StoreDelegationRequest $request, DelegateApprovals $action): RedirectResponse
    {
        $this->authorize('create', ApprovalDelegation::class);

        $data = $request->validated();
        /** @var User $delegator */
        $delegator = $request->user();

        if (isset($data['delegator_user_id']) && (int) $data['delegator_user_id'] !== (int) $delegator->id) {
            $this->authorize('createForOthers', ApprovalDelegation::class);
            $delegator = User::query()->findOrFail((int) $data['delegator_user_id']);
        }

        $delegate = User::query()->findOrFail((int) $data['delegate_user_id']);

        try {
            $action->execute(
                delegator: $delegator,
                delegate: $delegate,
                startsOn: CarbonImmutable::parse((string) $data['starts_on']),
                endsOn: CarbonImmutable::parse((string) $data['ends_on']),
                reason: (string) $data['reason'],
                requestTypes: $data['request_types'] ?? null,
            );
        } catch (DomainRuleViolation $e) {
            return back()->withInput()->with('toast', $e->translatedMessage());
        }

        return redirect()
            ->route('app.approval.delegations.index')
            ->with('toast', __('approval::screens.delegations.created'));
    }

    public function destroy(Request $request, string $delegation, RevokeDelegation $action): RedirectResponse
    {
        /** @var ApprovalDelegation $record */
        $record = ApprovalDelegation::query()->where('uuid', $delegation)->firstOrFail();
        $this->authorize('delete', $record);

        /** @var User $actor */
        $actor = $request->user();
        $action->execute($record, $actor);

        return redirect()
            ->route('app.approval.delegations.index')
            ->with('toast', __('approval::screens.delegations.revoked'));
    }
}
