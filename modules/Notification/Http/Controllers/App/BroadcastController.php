<?php

declare(strict_types=1);

namespace Modules\Notification\Http\Controllers\App;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Core\Enums\Portal;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;
use Modules\Notification\Actions\SendBroadcast;
use Modules\Notification\Data\BroadcastEstimate;
use Modules\Notification\Enums\NotificationChannel;
use Modules\Notification\Http\Requests\BroadcastRequest;
use Modules\Notification\Models\NotificationDispatch;
use Modules\Organization\Models\Branch;

/**
 * SCR-NTF-009: staff broadcast. Compose, estimate (recipients, SMS segments, credits), then publish
 * behind a level-2 confirmation.
 */
final class BroadcastController extends Controller
{
    public function create(Request $request): View
    {
        $this->authorize('createBroadcast', NotificationDispatch::class);

        return $this->form($request, null, []);
    }

    public function estimate(BroadcastRequest $request, SendBroadcast $action): View|RedirectResponse
    {
        try {
            $estimate = $action->estimate($request->roles(), $request->branchId(), $request->channels(), $request->content());
        } catch (DomainRuleViolation $e) {
            return back()->withInput()->with('toast', $e->translatedMessage());
        }

        $request->flash();

        return $this->form($request, $estimate, [
            'roles' => $request->roles(),
            'branch_id' => $request->branchId(),
            'channels' => array_map(static fn (NotificationChannel $channel): string => $channel->value, $request->channels()),
            ...$request->content(),
        ]);
    }

    public function store(BroadcastRequest $request, SendBroadcast $action): RedirectResponse
    {
        $this->authorize('publishBroadcast', NotificationDispatch::class);

        /** @var User $actor */
        $actor = $request->user();

        try {
            $operation = $action->execute(
                actor: $actor,
                roleSlugs: $request->roles(),
                branchId: $request->branchId(),
                channels: $request->channels(),
                content: $request->content(),
                reason: $request->reason(),
            );
        } catch (DomainRuleViolation $e) {
            return back()->withInput()->with('toast', $e->translatedMessage());
        }

        return redirect()
            ->route('app.notification.broadcasts.create')
            ->with('toast', trans_choice('notification::screens.broadcasts.published', $operation->total_items, ['count' => $operation->total_items]));
    }

    /**
     * @param  array<string, mixed>  $submitted
     */
    private function form(Request $request, ?BroadcastEstimate $estimate, array $submitted): View
    {
        /** @var Collection<int, Role> $roles */
        $roles = Role::query()
            ->where('portal', Portal::App->value)
            ->orderBy('name')
            ->get()
            ->unique('slug')
            ->values();

        $allowed = Tenancy::current()->allowedBranchIds;
        $branches = Branch::query()
            ->whereIn('id', $allowed === [] ? [0] : $allowed)
            ->orderBy('name')
            ->get();

        return view('notification::app.broadcasts.create', [
            'roles' => $roles,
            'branches' => $branches,
            'estimate' => $estimate,
            'submitted' => $submitted,
            'canPublish' => $request->user()?->can('publishBroadcast', NotificationDispatch::class) ?? false,
        ]);
    }
}
