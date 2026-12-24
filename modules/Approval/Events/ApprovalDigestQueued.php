<?php

declare(strict_types=1);

namespace Modules\Approval\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Route;
use Modules\Identity\Models\User;

/**
 * Fired by approvals:daily-digest for each approver with pending items.
 * Step prompt called this ApprovalDigestDue; NamingTest requires past tense.
 */
final class ApprovalDigestQueued implements ShouldDispatchAfterCommit
{
    use Dispatchable;
    use SerializesModels;

    /**
     * @param  list<int>  $pendingRequestIds
     */
    public function __construct(
        public readonly User $approver,
        public readonly array $pendingRequestIds,
        public readonly int $organizationId,
    ) {}

    /**
     * @return array<string, int|string|null>
     */
    public function notificationPayload(): array
    {
        return [
            'count' => count($this->pendingRequestIds),
            'url' => Route::has('app.approval.inbox.index') ? route('app.approval.inbox.index', [], false) : null,
        ];
    }
}
