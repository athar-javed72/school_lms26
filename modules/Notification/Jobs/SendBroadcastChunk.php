<?php

declare(strict_types=1);

namespace Modules\Notification\Jobs;

use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Core\Concerns\DispatchesWithTenant;
use Modules\Core\Models\BulkOperation;
use Modules\Core\Services\BulkOperationRunner;
use Modules\Identity\Models\User;
use Modules\Notification\Data\ResolvedRecipient;
use Modules\Notification\Services\NotificationDispatcher;
use Throwable;

/**
 * One chunk of a broadcast bulk operation (SCR-NTF-009). Each recipient goes through the normal
 * engine pipeline, so preferences, quiet hours, credits and dedupe still apply.
 */
final class SendBroadcastChunk implements ShouldQueue
{
    use Batchable;
    use Dispatchable;
    use DispatchesWithTenant;
    use InteractsWithQueue;
    use Queueable;

    /** Progress is recorded once per chunk, so a failed chunk is counted rather than retried. */
    public int $tries = 1;

    /**
     * @param  list<int>  $userIds
     * @param  list<string>  $channels
     * @param  array{title: string, title_ur: string, message: string, message_ur: string}  $payload
     */
    public function __construct(
        public readonly string $broadcastRef,
        public readonly array $userIds,
        public readonly array $channels,
        public readonly array $payload,
        public readonly ?int $branchId,
        public readonly int $actorId,
    ) {
        $this->captureTenantContext();
    }

    public function handle(NotificationDispatcher $dispatcher, BulkOperationRunner $runner): void
    {
        if ($this->batch()?->cancelled() === true) {
            return;
        }

        $operationId = BulkOperation::query()
            ->where('parameters->broadcast_ref', $this->broadcastRef)
            ->value('id');

        $recipients = User::query()
            ->whereIn('id', $this->userIds === [] ? [0] : $this->userIds)
            ->whereNull('deactivated_at')
            ->get()
            ->map(static fn (User $user): ResolvedRecipient => ResolvedRecipient::fromUser($user))
            ->values()
            ->all();

        $failed = count($this->userIds) - count($recipients);

        try {
            if ($recipients !== []) {
                $dispatcher->dispatchEventKey('notification.broadcast', $this->payload, null, [
                    'branch_id' => $this->branchId,
                    'user_id' => $this->actorId,
                    'recipients' => $recipients,
                    'channels' => $this->channels,
                    'dedupe_salt' => $this->broadcastRef,
                ]);
            }
        } catch (Throwable $exception) {
            if (is_numeric($operationId)) {
                $runner->recordChunkProgress((int) $operationId, count($this->userIds), count($this->userIds));
            }

            throw $exception;
        }

        if (is_numeric($operationId)) {
            $runner->recordChunkProgress((int) $operationId, count($this->userIds), max(0, $failed));
        }
    }
}
