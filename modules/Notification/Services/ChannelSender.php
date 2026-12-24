<?php

declare(strict_types=1);

namespace Modules\Notification\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Modules\Identity\Models\User;
use Modules\Notification\Data\ProviderResult;
use Modules\Notification\Data\SendOutcome;
use Modules\Notification\Enums\DeliveryAttemptStatus;
use Modules\Notification\Enums\DispatchStatus;
use Modules\Notification\Enums\NotificationChannel;
use Modules\Notification\Models\NotificationDeliveryAttempt;
use Modules\Notification\Models\NotificationDispatch;
use Modules\Notification\Notifications\TemplatedMail;
use Modules\Notification\Notifications\TemplatedNotification;
use Modules\Notification\Support\NotificationEventRegistry;
use Throwable;

/**
 * Sends one dispatch row on its channel. Retry policy (AC-NTF-03): the same provider is retried
 * after 1, 5 and 15 minutes, then the next active provider is tried, then the dispatch fails with
 * the provider error recorded on its last delivery attempt.
 */
final class ChannelSender
{
    /** Seconds before retry 1, 2 and 3 on the same provider. */
    public const RETRY_DELAYS = [60, 300, 900];

    public const ATTEMPTS_PER_PROVIDER = 4;

    public function __construct(
        private readonly SmsGatewayFactory $gateways,
        private readonly NotificationEventRegistry $events,
        private readonly SmsSegmentCounter $segments,
    ) {}

    /**
     * $subject and $body override the stored snapshot when it masks sensitive values.
     */
    public function send(
        NotificationDispatch $dispatch,
        ?string $subject = null,
        ?string $body = null,
        ?string $url = null,
    ): SendOutcome {
        if ($dispatch->status !== DispatchStatus::Queued) {
            return SendOutcome::done();
        }

        $subject ??= $dispatch->rendered_subject;
        $body ??= $dispatch->rendered_body;

        return match ($dispatch->channel) {
            NotificationChannel::Sms => $this->sendSms($dispatch, $body),
            NotificationChannel::Email => $this->sendEmail($dispatch, (string) $subject, $body, $url),
            NotificationChannel::InApp => $this->sendInApp($dispatch, (string) $subject, $body, $url),
            default => $this->unsupported($dispatch),
        };
    }

    private function sendSms(NotificationDispatch $dispatch, string $body): SendOutcome
    {
        $definition = $this->events->find($dispatch->event_key);
        $identityCritical = $definition !== null && $definition->isIdentityCritical;
        $candidates = $this->gateways->candidates($identityCritical);

        if ($candidates === []) {
            $this->recordAttempt($dispatch, null, ProviderResult::failed(
                'No active SMS provider is configured for this organization.',
                ['driver' => 'none'],
            ));
            $this->markFailed($dispatch);

            return SendOutcome::done();
        }

        $usedByProvider = $this->attemptCounts($dispatch);
        $unicode = $this->segments->isUnicode($body);

        foreach ($candidates as $candidate) {
            $used = $usedByProvider[$candidate->attemptKey()] ?? 0;
            if ($used >= self::ATTEMPTS_PER_PROVIDER) {
                continue;
            }

            if ($candidate->rateLimitPerMinute !== null && $candidate->rateLimitPerMinute > 0) {
                $limiterKey = $candidate->limiterKey((int) $dispatch->organization_id);
                if (RateLimiter::tooManyAttempts($limiterKey, $candidate->rateLimitPerMinute)) {
                    return SendOutcome::retryIn(max(1, RateLimiter::availableIn($limiterKey)));
                }

                RateLimiter::hit($limiterKey, 60);
            }

            try {
                $result = $candidate->gateway->send($dispatch->recipient_address, $body, $unicode);
            } catch (Throwable $exception) {
                $result = ProviderResult::failed(
                    'Gateway error: '.Str::limit($exception->getMessage(), 300, ''),
                    ['driver' => $candidate->label],
                );
            }

            $this->recordAttempt($dispatch, $candidate->providerId, $result);

            if ($result->success) {
                $dispatch->forceFill([
                    'status' => DispatchStatus::Sent->value,
                    'sent_at' => CarbonImmutable::now(),
                    'notification_provider_id' => $candidate->providerId,
                    'provider_message_id' => $result->providerMessageId,
                    'cost_units' => $result->costUnits,
                ])->save();

                return SendOutcome::done();
            }

            $used++;
            $usedByProvider[$candidate->attemptKey()] = $used;

            if ($used < self::ATTEMPTS_PER_PROVIDER) {
                return SendOutcome::retryIn(self::RETRY_DELAYS[$used - 1]);
            }
        }

        $this->markFailed($dispatch);

        return SendOutcome::done();
    }

    private function sendEmail(NotificationDispatch $dispatch, string $subject, string $body, ?string $url): SendOutcome
    {
        $used = $this->attemptCounts($dispatch)[0] ?? 0;
        if ($used >= self::ATTEMPTS_PER_PROVIDER) {
            $this->markFailed($dispatch);

            return SendOutcome::done();
        }

        $summary = [
            'driver' => 'mail',
            'mailer' => (string) config('mail.default'),
            'to' => $this->maskEmail($dispatch->recipient_address),
            'locale' => $dispatch->locale,
            'body_length' => mb_strlen($body),
        ];

        try {
            Mail::to($dispatch->recipient_address)->send(new TemplatedMail(
                subjectLine: $subject,
                bodyText: $body,
                messageLocale: $dispatch->locale,
                actionUrl: $url,
                eventKey: $dispatch->event_key,
            ));
            $result = ProviderResult::succeeded(null, $summary);
        } catch (Throwable $exception) {
            $result = ProviderResult::failed(
                class_basename($exception).': '.Str::limit($exception->getMessage(), 300, ''),
                $summary,
            );
        }

        $this->recordAttempt($dispatch, null, $result);

        if ($result->success) {
            $dispatch->forceFill([
                'status' => DispatchStatus::Sent->value,
                'sent_at' => CarbonImmutable::now(),
            ])->save();

            return SendOutcome::done();
        }

        $used++;
        if ($used < self::ATTEMPTS_PER_PROVIDER) {
            return SendOutcome::retryIn(self::RETRY_DELAYS[$used - 1]);
        }

        $this->markFailed($dispatch);

        return SendOutcome::done();
    }

    private function sendInApp(NotificationDispatch $dispatch, string $title, string $body, ?string $url): SendOutcome
    {
        $summary = ['driver' => 'database', 'notifiable' => $dispatch->recipient_type.':'.$dispatch->recipient_id];

        $user = $dispatch->recipient_type === 'user'
            ? User::query()->whereKey($dispatch->recipient_id)->first()
            : null;

        if (! $user instanceof User) {
            $this->recordAttempt($dispatch, null, ProviderResult::failed('In-app recipient is not an active user.', $summary));
            $this->markFailed($dispatch);

            return SendOutcome::done();
        }

        try {
            Notification::sendNow($user, new TemplatedNotification(
                title: $title,
                body: $body,
                url: $url,
                eventKey: $dispatch->event_key,
                dispatchId: (int) $dispatch->id,
                organizationId: (int) $dispatch->organization_id,
            ));
        } catch (Throwable $exception) {
            $this->recordAttempt($dispatch, null, ProviderResult::failed(
                class_basename($exception).': '.Str::limit($exception->getMessage(), 300, ''),
                $summary,
            ));

            throw $exception;
        }

        $this->recordAttempt($dispatch, null, ProviderResult::succeeded(null, $summary));

        $now = CarbonImmutable::now();
        $dispatch->forceFill([
            'status' => DispatchStatus::Delivered->value,
            'sent_at' => $now,
            'delivered_at' => $now,
        ])->save();

        return SendOutcome::done();
    }

    private function unsupported(NotificationDispatch $dispatch): SendOutcome
    {
        $this->recordAttempt($dispatch, null, ProviderResult::failed(
            "Channel [{$dispatch->channel->value}] is not available in this release.",
            ['driver' => 'none'],
        ));
        $this->markFailed($dispatch);

        return SendOutcome::done();
    }

    /**
     * @return array<int, int> provider id (0 for providerless routes) => attempts made
     */
    private function attemptCounts(NotificationDispatch $dispatch): array
    {
        $counts = [];

        $rows = NotificationDeliveryAttempt::query()
            ->where('notification_dispatch_id', $dispatch->id)
            ->get(['notification_provider_id']);

        foreach ($rows as $row) {
            $key = $row->notification_provider_id ?? 0;
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        return $counts;
    }

    private function recordAttempt(NotificationDispatch $dispatch, ?int $providerId, ProviderResult $result): void
    {
        $attemptNo = NotificationDeliveryAttempt::query()
            ->where('notification_dispatch_id', $dispatch->id)
            ->count() + 1;

        NotificationDeliveryAttempt::query()->create([
            'notification_dispatch_id' => (int) $dispatch->id,
            'attempt_no' => min(255, $attemptNo),
            'notification_provider_id' => $providerId,
            'request_summary' => $result->requestSummary,
            'response_code' => $result->responseCode !== null ? Str::limit($result->responseCode, 20, '') : null,
            'response_body' => $result->responseBody !== null ? Str::limit($result->responseBody, 500, '') : null,
            'status' => $result->success ? DeliveryAttemptStatus::Succeeded->value : DeliveryAttemptStatus::Failed->value,
            'error' => $result->error !== null ? Str::limit($result->error, 500, '') : null,
            'created_at' => CarbonImmutable::now(),
        ]);
    }

    private function markFailed(NotificationDispatch $dispatch): void
    {
        $dispatch->forceFill(['status' => DispatchStatus::Failed->value])->save();
    }

    private function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 1).'***@'.$domain;
    }
}
