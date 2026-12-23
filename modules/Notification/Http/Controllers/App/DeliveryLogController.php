<?php

declare(strict_types=1);

namespace Modules\Notification\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Core\Contracts\Authorization\PermissionChecker;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Models\User;
use Modules\Notification\Actions\ResendFailedDispatch;
use Modules\Notification\Enums\DispatchStatus;
use Modules\Notification\Enums\NotificationChannel;
use Modules\Notification\Models\NotificationDispatch;
use Modules\Notification\Queries\DeliveryLogQuery;
use Modules\Notification\Services\RuleCatalog;

/**
 * SCR-NTF-008: dispatch rows with their provider attempts, and resend of failed messages.
 */
final class DeliveryLogController extends Controller
{
    public function index(Request $request, DeliveryLogQuery $query, RuleCatalog $catalog, PermissionChecker $permissions): View
    {
        $this->authorize('viewAny', NotificationDispatch::class);

        /** @var array{recipient?: string|null, event?: string|null, channel?: string|null, status?: string|null, from?: string|null, to?: string|null} $filters */
        $filters = $request->validate([
            'recipient' => ['nullable', 'string', 'max:191'],
            'event' => ['nullable', 'string', 'max:80'],
            'channel' => ['nullable', Rule::enum(NotificationChannel::class)],
            'status' => ['nullable', Rule::enum(DispatchStatus::class)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $timezone = Tenancy::current()->timezone ?? 'Asia/Karachi';

        $dispatches = $query->paginate($filters, $this->visibleBranchIds($user, $permissions), $timezone);

        $recipientNames = User::query()
            ->whereIn('id', $dispatches->getCollection()
                ->where('recipient_type', 'user')
                ->pluck('recipient_id')
                ->unique()
                ->values()
                ->all())
            ->pluck('name', 'id')
            ->all();

        [$from, $to] = $query->window($filters, $timezone);

        return view('notification::app.delivery-logs.index', [
            'dispatches' => $dispatches,
            'filters' => $filters,
            'from' => $from->setTimezone($timezone)->toDateString(),
            'to' => $to->setTimezone($timezone)->subDay()->toDateString(),
            'events' => array_keys($catalog->definitions()),
            'channels' => NotificationChannel::supported(),
            'statuses' => DispatchStatus::cases(),
            'recipientNames' => $recipientNames,
        ]);
    }

    public function show(Request $request, string $dispatch, ResendFailedDispatch $resend): View
    {
        $record = $this->find($dispatch);
        $this->authorize('view', $record);

        $record->load(['attempts' => static fn ($query) => $query->orderBy('attempt_no')->orderBy('created_at')]);

        $recipient = $record->recipient_type === 'user'
            ? User::query()->find($record->recipient_id)
            : null;

        return view('notification::app.delivery-logs.show', [
            'dispatch' => $record,
            'recipient' => $recipient,
            'canResend' => ($request->user()?->can('resend', $record) ?? false) && $resend->canResend($record),
        ]);
    }

    public function resend(Request $request, string $dispatch, ResendFailedDispatch $action): RedirectResponse
    {
        $record = $this->find($dispatch);
        $this->authorize('resend', $record);

        /** @var User $actor */
        $actor = $request->user();

        try {
            $copy = $action->execute($actor, $record);
        } catch (DomainRuleViolation $e) {
            return back()->with('toast', $e->translatedMessage());
        }

        return redirect()
            ->route('app.notification.delivery_logs.show', $copy->id)
            ->with('toast', __('notification::screens.delivery_logs.resent'));
    }

    private function find(string $id): NotificationDispatch
    {
        abort_unless(ctype_digit($id), 404);

        /** @var NotificationDispatch $record */
        $record = NotificationDispatch::query()->whereKey((int) $id)->firstOrFail();

        return $record;
    }

    /**
     * @return list<int>|null null when the viewer sees the whole organization
     */
    private function visibleBranchIds(User $user, PermissionChecker $permissions): ?array
    {
        $visibility = $permissions->visibility($user, 'notification.delivery_log.view', Tenancy::current()->activeBranchId);

        if ($visibility === VisibilityLevel::Organization) {
            return null;
        }

        return array_map('intval', Tenancy::current()->allowedBranchIds);
    }
}
