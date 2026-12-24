<?php

declare(strict_types=1);

namespace Modules\Notification\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Models\User;
use Modules\Notification\Enums\DispatchStatus;
use Modules\Notification\Enums\NotificationChannel;
use Modules\Notification\Models\NotificationDispatch;
use Modules\Notification\Services\NotificationDispatcher;
use Modules\Notification\Services\SmsCreditGuard;
use Modules\Notification\Support\NotificationEventRegistry;

/**
 * SCR-NTF-008 resend: queues a fresh copy of a failed dispatch so the original row keeps its
 * attempt history and the new row gets a full provider retry budget. Messages whose stored
 * snapshot is masked (OTP codes) cannot be resent; the user asks for a new code instead.
 */
final class ResendFailedDispatch
{
    public function __construct(
        private readonly NotificationEventRegistry $events,
        private readonly NotificationDispatcher $dispatcher,
        private readonly SmsCreditGuard $credits,
        private readonly AuditRecorder $auditRecorder,
    ) {}

    public function canResend(NotificationDispatch $dispatch): bool
    {
        if ($dispatch->status !== DispatchStatus::Failed || ! $dispatch->channel->isSupported()) {
            return false;
        }

        $definition = $this->events->find($dispatch->event_key);

        return $definition !== null && $definition->sensitivePlaceholders === [];
    }

    public function execute(User $actor, NotificationDispatch $dispatch): NotificationDispatch
    {
        if ($dispatch->status !== DispatchStatus::Failed) {
            throw new DomainRuleViolation(
                errorCode: 'notification.resend_not_failed',
                translationKey: 'notification::errors.resend_not_failed',
            );
        }

        if (! $this->canResend($dispatch)) {
            throw new DomainRuleViolation(
                errorCode: 'notification.resend_sensitive',
                translationKey: 'notification::errors.resend_sensitive',
            );
        }

        $definition = $this->events->find($dispatch->event_key);
        if ($dispatch->channel === NotificationChannel::Sms
            && ! $this->credits->allows((int) $dispatch->organization_id, (int) ($dispatch->segments ?? 1), $definition->isUrgent ?? false)) {
            throw new DomainRuleViolation(
                errorCode: 'notification.resend_no_credits',
                translationKey: 'notification::errors.resend_no_credits',
            );
        }

        return DB::transaction(function () use ($actor, $dispatch): NotificationDispatch {
            /** @var NotificationDispatch $copy */
            $copy = NotificationDispatch::query()->create([
                'branch_id' => $dispatch->branch_id,
                'event_key' => $dispatch->event_key,
                'channel' => $dispatch->channel->value,
                'recipient_type' => $dispatch->recipient_type,
                'recipient_id' => $dispatch->recipient_id,
                'recipient_address' => $dispatch->recipient_address,
                'notification_template_id' => $dispatch->notification_template_id,
                'locale' => $dispatch->locale,
                'rendered_subject' => $dispatch->rendered_subject,
                'rendered_body' => $dispatch->rendered_body,
                'segments' => $dispatch->segments,
                'dedupe_key' => hash('sha256', $dispatch->dedupe_key.'|resend|'.Str::ulid()),
                'status' => DispatchStatus::Queued->value,
                'source_type' => $dispatch->source_type,
                'source_id' => $dispatch->source_id,
                'created_at' => now(),
            ]);

            $this->dispatcher->enqueue($copy);

            $this->auditRecorder->record(new AuditEntry(
                action: 'notification.dispatch.resent',
                module: 'notification',
                auditableType: 'notification_dispatch',
                auditableId: (int) $copy->id,
                newValues: [
                    'original_dispatch_id' => (int) $dispatch->id,
                    'event_key' => $dispatch->event_key,
                    'channel' => $dispatch->channel->value,
                ],
                metadata: ['actor_id' => (int) $actor->id],
            ));

            return $copy;
        });
    }
}
