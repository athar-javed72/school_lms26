<?php

declare(strict_types=1);

namespace Modules\Approval\Concerns;

use Illuminate\Support\Facades\Route;
use Modules\Approval\Models\ApprovalRequest;
use Modules\Identity\Models\User;

/**
 * Placeholder values for approval notification templates (read by the Notification engine by convention).
 * Only request metadata is exposed; the payload under review never reaches a message.
 *
 * @property-read ApprovalRequest $request
 */
trait DescribesRequestForNotifications
{
    /**
     * @return array<string, string|null>
     */
    public function notificationPayload(): array
    {
        $request = $this->request;
        $requesterName = User::query()->whereKey($request->requester_user_id)->value('name');
        [$decision, $decisionUr] = $this->notificationDecision();

        return [
            'request_no' => $request->request_no,
            'title' => $request->title,
            'request_type' => $request->request_type,
            'requester_name' => is_string($requesterName) ? $requesterName : '',
            'decision' => $decision,
            'decision_ur' => $decisionUr,
            'url' => Route::has('app.approval.requests.show')
                ? route('app.approval.requests.show', ['request' => $request->uuid], false)
                : null,
        ];
    }

    /**
     * English and Urdu decision words, so each template locale reads naturally.
     *
     * @return array{0: string|null, 1: string|null}
     */
    private function notificationDecision(): array
    {
        $key = match (class_basename(static::class)) {
            'ApprovalRequestApproved' => 'approved',
            'ApprovalRequestRejected' => 'rejected',
            'ApprovalRequestReturned' => 'returned',
            'ApprovalRequestWithdrawn' => 'withdrawn',
            default => null,
        };

        if ($key === null) {
            return [null, null];
        }

        return [
            (string) __("approval::notifications.decision.{$key}", [], 'en'),
            (string) __("approval::notifications.decision.{$key}", [], 'ur'),
        ];
    }
}
