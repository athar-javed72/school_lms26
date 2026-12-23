<?php

declare(strict_types=1);

namespace Modules\Notification\Actions;

use Illuminate\Support\Str;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Models\BulkOperation;
use Modules\Core\Services\BulkOperationRunner;
use Modules\Identity\Models\User;
use Modules\Notification\Data\BroadcastEstimate;
use Modules\Notification\Enums\NotificationChannel;
use Modules\Notification\Jobs\SendBroadcastChunk;
use Modules\Notification\Services\BroadcastAudience;

/**
 * SCR-NTF-009 publish: fans a staff broadcast out as a bulk operation (DEC-245). Every recipient
 * goes through the engine, so preferences, quiet hours and SMS credits still apply per message.
 *
 * Runs without a wrapping transaction: the bulk operation row must be committed before the
 * queued chunks look it up.
 */
final class SendBroadcast
{
    public const OPERATION_TYPE = 'notification.broadcast';

    public const CHUNK_SIZE = 100;

    public function __construct(
        private readonly BroadcastAudience $audience,
        private readonly BulkOperationRunner $runner,
        private readonly AuditRecorder $auditRecorder,
    ) {}

    /**
     * @param  list<string>  $roleSlugs
     * @param  list<NotificationChannel>  $channels
     * @param  array{title: string, title_ur?: string|null, message: string, message_ur?: string|null}  $content
     */
    public function estimate(array $roleSlugs, ?int $branchId, array $channels, array $content): BroadcastEstimate
    {
        $channels = $this->supported($channels);

        return $this->audience->estimate($roleSlugs, $branchId, $channels, $content['message'], $content['message_ur'] ?? null);
    }

    /**
     * @param  list<string>  $roleSlugs
     * @param  list<NotificationChannel>  $channels
     * @param  array{title: string, title_ur?: string|null, message: string, message_ur?: string|null}  $content
     */
    public function execute(
        User $actor,
        array $roleSlugs,
        ?int $branchId,
        array $channels,
        array $content,
        string $reason,
    ): BulkOperation {
        $channels = $this->supported($channels);
        $estimate = $this->audience->estimate($roleSlugs, $branchId, $channels, $content['message'], $content['message_ur'] ?? null);

        if ($estimate->recipients === 0) {
            throw new DomainRuleViolation(
                errorCode: 'notification.broadcast_no_recipients',
                translationKey: 'notification::errors.broadcast_no_recipients',
            );
        }

        if (in_array(NotificationChannel::Sms, $channels, true) && $estimate->exceedsCredits()) {
            throw new DomainRuleViolation(
                errorCode: 'notification.broadcast_credits_exceeded',
                translationKey: 'notification::errors.broadcast_credits_exceeded',
                context: [
                    'segments' => $estimate->totalSegments,
                    'remaining' => (int) $estimate->remainingCredits,
                ],
            );
        }

        $title = trim($content['title']);
        $message = trim($content['message']);
        $payload = [
            'title' => $title,
            'title_ur' => $this->orFallback($content['title_ur'] ?? null, $title),
            'message' => $message,
            'message_ur' => $this->orFallback($content['message_ur'] ?? null, $message),
        ];

        $userIds = [];
        foreach ($this->audience->recipients($roleSlugs, $branchId) as $recipient) {
            if ($recipient->userId !== null) {
                $userIds[] = $recipient->userId;
            }
        }
        $userIds = array_values(array_unique($userIds));

        $reference = (string) Str::ulid();
        $channelValues = array_map(static fn (NotificationChannel $channel): string => $channel->value, $channels);

        $jobs = [];
        foreach (array_chunk($userIds, self::CHUNK_SIZE) as $chunk) {
            $jobs[] = new SendBroadcastChunk($reference, $chunk, $channelValues, $payload, $branchId, (int) $actor->id);
        }

        $operation = $this->runner->start(
            operationType: self::OPERATION_TYPE,
            userId: (int) $actor->id,
            totalItems: count($userIds),
            jobs: $jobs,
            parameters: [
                'broadcast_ref' => $reference,
                'roles' => $roleSlugs,
                'branch_id' => $branchId,
                'channels' => $channelValues,
                'title' => $title,
                'estimated_sms_segments' => $estimate->totalSegments,
            ],
            branchId: $branchId,
        );

        $this->auditRecorder->record(new AuditEntry(
            action: 'notification.broadcast.published',
            module: 'notification',
            auditableType: 'bulk_operation',
            auditableId: (int) $operation->id,
            auditableUuid: $operation->uuid,
            newValues: [
                'title' => $title,
                'roles' => $roleSlugs,
                'branch_id' => $branchId,
                'channels' => $channelValues,
                'recipients' => count($userIds),
                'estimated_sms_segments' => $estimate->totalSegments,
            ],
            reason: $reason,
        ));

        return $operation;
    }

    /**
     * @param  list<NotificationChannel>  $channels
     * @return list<NotificationChannel>
     */
    private function supported(array $channels): array
    {
        $supported = [];
        foreach ($channels as $channel) {
            if ($channel->isSupported() && ! in_array($channel, $supported, true)) {
                $supported[] = $channel;
            }
        }

        if ($supported === []) {
            throw new DomainRuleViolation(
                errorCode: 'notification.broadcast_channels_required',
                translationKey: 'notification::errors.broadcast_channels_required',
            );
        }

        return $supported;
    }

    private function orFallback(?string $value, string $fallback): string
    {
        $value = trim((string) $value);

        return $value !== '' ? $value : $fallback;
    }
}
