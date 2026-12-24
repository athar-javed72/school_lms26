<?php

declare(strict_types=1);

namespace Modules\Notification\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Core\Tenancy\Tenancy;
use Modules\Notification\Data\ImperativeNotification;
use Modules\Notification\Data\NotificationEventDefinition;
use Modules\Notification\Data\ResolvedRecipient;
use Modules\Notification\Enums\DispatchStatus;
use Modules\Notification\Enums\NotificationChannel;
use Modules\Notification\Jobs\SendDispatch;
use Modules\Notification\Models\NotificationDispatch;
use Modules\Notification\Models\NotificationPreference;
use Modules\Notification\Models\NotificationRule;
use Modules\Notification\Models\NotificationTemplate;
use Modules\Notification\Support\NotificationEventRegistry;
use Modules\Notification\Support\RecipientResolverRegistry;

/**
 * The single delivery pipeline (D11 11.27):
 * rule -> recipients -> preferences -> language -> dedupe -> SMS credit -> quiet hours
 * -> notification_dispatches snapshot -> SendDispatch on notifications (or critical) queue.
 *
 * @phpstan-type EffectiveRule array{
 *     enabled: bool,
 *     critical: bool,
 *     channels: list<NotificationChannel>,
 *     resolvers: list<string|array<string, mixed>>,
 *     quiet_hours_exempt: bool,
 *     conditions: array<int|string, mixed>
 * }
 */
final class NotificationDispatcher
{
    private const MASK = '******';

    public function __construct(
        private readonly NotificationEventRegistry $events,
        private readonly RecipientResolverRegistry $resolvers,
        private readonly EventInspector $inspector,
        private readonly TemplateRenderer $renderer,
        private readonly SmsSegmentCounter $segments,
        private readonly QuietHoursEvaluator $quietHours,
        private readonly DedupeService $dedupe,
        private readonly SmsCreditGuard $credits,
        private readonly TenantRunner $tenants,
    ) {}

    /**
     * Dispatch every notification event registered for the domain event's class.
     *
     * @return list<NotificationDispatch>
     */
    public function dispatch(object $event): array
    {
        $created = [];

        foreach ($this->events->forEventClass($event::class) as $definition) {
            $context = [
                'organization_id' => $this->inspector->organizationId($event),
                'branch_id' => $this->inspector->branchId($event),
                'user_id' => $this->inspector->userId($event),
            ];

            array_push($created, ...$this->run(
                $definition,
                $event,
                $this->inspector->payload($event),
                $this->inspector->source($event),
                $context,
            ));
        }

        return $created;
    }

    /**
     * Dispatch by event key without a domain event (OTP, invitations, engine warnings).
     *
     * Supported $context keys: organization_id, branch_id, user_id, institution_id,
     * recipients (list<ResolvedRecipient>, bypasses resolvers), channels (list<string>, overrides the rule),
     * dedupe_salt (string; makes each call unique), url (string; in-app link).
     *
     * @param  array<string, mixed>  $payload  Placeholder values
     * @param  array<string, mixed>  $context
     * @return list<NotificationDispatch>
     */
    public function dispatchEventKey(string $key, array $payload, ?object $source = null, array $context = []): array
    {
        $definition = $this->events->get($key);

        $organizationId = $this->positiveInt($context['organization_id'] ?? null)
            ?? ($source !== null ? $this->inspector->organizationId($source) : null)
            ?? Tenancy::current()->organizationId;
        $userId = $this->positiveInt($context['user_id'] ?? null)
            ?? ($source !== null ? $this->inspector->userId($source) : null);
        $branchId = $this->positiveInt($context['branch_id'] ?? null)
            ?? ($source !== null ? $this->inspector->branchId($source) : null);

        $event = new ImperativeNotification(
            eventKey: $key,
            payload: $payload,
            source: $source,
            organizationId: $organizationId,
            userId: $userId,
            branchId: $branchId,
        );

        $sourceRef = null;
        if ($source instanceof Model) {
            $sourceKey = $source->getKey();
            $sourceRef = is_numeric($sourceKey)
                ? ['type' => mb_substr($source->getMorphClass(), 0, 40), 'id' => (int) $sourceKey]
                : null;
        } elseif ($source !== null) {
            $sourceRef = $this->inspector->source($source);
        }

        return $this->run($definition, $event, $payload, $sourceRef, [
            ...$context,
            'organization_id' => $organizationId,
            'branch_id' => $branchId,
            'user_id' => $userId,
        ]);
    }

    /**
     * Queue a dispatch row for sending. Sensitive values (OTP codes) travel only in the encrypted job.
     */
    public function enqueue(
        NotificationDispatch $dispatch,
        ?string $subject = null,
        ?string $body = null,
        ?string $url = null,
    ): void {
        $definition = $this->events->find($dispatch->event_key);

        $job = new SendDispatch((int) $dispatch->id, $subject, $body, $url);
        $job->onQueue($definition?->usesCriticalQueue() === true ? SendDispatch::CRITICAL_QUEUE : SendDispatch::QUEUE);
        $job->captureTenantContext();

        dispatch($job)->afterCommit();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array{type: string, id: int}|null  $source
     * @param  array<string, mixed>  $context
     * @return list<NotificationDispatch>
     */
    private function run(
        NotificationEventDefinition $definition,
        object $event,
        array $payload,
        ?array $source,
        array $context,
    ): array {
        $organizationId = $this->positiveInt($context['organization_id'] ?? null);
        if ($organizationId === null) {
            Log::warning('Notification event skipped: no organization could be determined.', [
                'event_key' => $definition->eventKey,
            ]);

            return [];
        }

        $context['organization_id'] = $organizationId;

        return $this->tenants->run(
            $organizationId,
            fn (): array => $this->runForOrganization($definition, $event, $payload, $source, $context),
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array{type: string, id: int}|null  $source
     * @param  array<string, mixed>  $context
     * @return list<NotificationDispatch>
     */
    private function runForOrganization(
        NotificationEventDefinition $definition,
        object $event,
        array $payload,
        ?array $source,
        array $context,
    ): array {
        $rule = $this->effectiveRule($definition);
        if (! $rule['enabled'] || ! $this->conditionsPass($rule['conditions'], $payload)) {
            return [];
        }

        $channels = $this->channelsFor($rule, $context);
        if ($channels === []) {
            return [];
        }

        $recipients = $this->recipientsFor($rule, $event, $context);
        if ($recipients === []) {
            return [];
        }

        $now = CarbonImmutable::now();
        $created = [];

        foreach ($recipients as $recipient) {
            foreach ($channels as $channel) {
                $address = $recipient->addressFor($channel);
                if ($address === null || $address === '') {
                    continue;
                }

                $dispatch = $this->createDispatch(
                    $definition,
                    $rule,
                    $recipient,
                    $channel,
                    $address,
                    $payload,
                    $source,
                    $context,
                    $now,
                );

                if ($dispatch !== null) {
                    $created[] = $dispatch;
                }
            }
        }

        return $created;
    }

    /**
     * @param  EffectiveRule  $rule
     * @param  array<string, mixed>  $payload
     * @param  array{type: string, id: int}|null  $source
     * @param  array<string, mixed>  $context
     */
    private function createDispatch(
        NotificationEventDefinition $definition,
        array $rule,
        ResolvedRecipient $recipient,
        NotificationChannel $channel,
        string $address,
        array $payload,
        ?array $source,
        array $context,
        CarbonImmutable $now,
    ): ?NotificationDispatch {
        $organizationId = (int) $context['organization_id'];
        $locale = $this->localeFor($recipient, $organizationId);

        $institutionId = $this->positiveInt($context['institution_id'] ?? null);
        [$template, $templateId] = $this->templateFor($definition, $channel, $locale, $institutionId);
        if ($template === null) {
            return null;
        }

        $values = [...$this->globalPlaceholders($organizationId, $locale), ...$payload];
        $stored = $values;
        $hasSensitive = false;
        foreach ($definition->sensitivePlaceholders as $placeholder) {
            if (array_key_exists($placeholder, $stored)) {
                $stored[$placeholder] = self::MASK;
                $hasSensitive = true;
            }
        }

        $subjectTemplate = $template['subject'] ?? $template['title'] ?? null;
        $storedSubject = is_string($subjectTemplate) && $subjectTemplate !== ''
            ? Str::limit($this->renderer->render($subjectTemplate, $stored), 200, '')
            : null;
        $storedBody = $this->renderer->render($template['body'], $stored);
        if ($storedBody === '') {
            return null;
        }

        $sendSubject = null;
        $sendBody = null;
        if ($hasSensitive) {
            $sendSubject = is_string($subjectTemplate) && $subjectTemplate !== ''
                ? $this->renderer->render($subjectTemplate, $values)
                : null;
            $sendBody = $this->renderer->render($template['body'], $values);
        }

        $urlTemplate = $template['url'] ?? null;
        $url = is_string($context['url'] ?? null) ? $context['url'] : (is_string($values['url'] ?? null) ? $values['url'] : null);
        if ($url === null && is_string($urlTemplate) && $urlTemplate !== '') {
            $url = $this->renderer->render($urlTemplate, $values);
        }

        $segments = $channel === NotificationChannel::Sms
            ? min(255, $this->segments->segments($sendBody ?? $storedBody))
            : null;

        $status = DispatchStatus::Queued;
        $scheduledFor = null;

        if (! $rule['critical']
            && $recipient->userId !== null
            && $this->optedOut($recipient->userId, $definition->eventKey, $channel)) {
            $status = DispatchStatus::SkippedPreference;
        }

        $salt = is_string($context['dedupe_salt'] ?? null) ? $context['dedupe_salt'] : null;
        $dedupeKey = $this->dedupe->hash(
            $definition->eventKey,
            $recipient,
            $channel,
            $source['type'] ?? null,
            $source['id'] ?? null,
            $salt,
        );

        if ($status === DispatchStatus::Queued && $this->dedupe->isDuplicate($dedupeKey, $now)) {
            $status = DispatchStatus::SkippedDuplicate;
        }

        if ($status === DispatchStatus::Queued
            && $channel === NotificationChannel::Sms
            && ! $this->credits->allows($organizationId, (int) $segments, $definition->isUrgent, $now)) {
            $status = DispatchStatus::SkippedQuota;
        }

        if ($status === DispatchStatus::Queued) {
            // Sensitive content is not stored, so it can never wait for a later release.
            $bypassQuietHours = $definition->isUrgent || $rule['quiet_hours_exempt'] || $hasSensitive;
            $holdUntil = $this->quietHours->holdUntil($organizationId, $channel, $bypassQuietHours, $now);
            if ($holdUntil !== null) {
                $status = DispatchStatus::HeldQuietHours;
                $scheduledFor = $holdUntil;
            }
        }

        $dispatch = NotificationDispatch::query()->create([
            'branch_id' => $this->positiveInt($context['branch_id'] ?? null),
            'event_key' => $definition->eventKey,
            'channel' => $channel->value,
            'recipient_type' => mb_substr($recipient->recipientType, 0, 40),
            'recipient_id' => max(0, $recipient->recipientId),
            'recipient_address' => mb_substr($address, 0, 191),
            'notification_template_id' => $templateId,
            'locale' => $locale,
            'rendered_subject' => $storedSubject,
            'rendered_body' => $storedBody,
            'segments' => $segments,
            'dedupe_key' => $dedupeKey,
            'status' => $status->value,
            'scheduled_for' => $scheduledFor,
            'source_type' => $source['type'] ?? null,
            'source_id' => $source['id'] ?? null,
            'created_at' => $now,
        ]);

        if ($status === DispatchStatus::Queued) {
            $this->enqueue($dispatch, $sendSubject, $sendBody, $url);
        }

        return $dispatch;
    }

    /**
     * Organization row when customized, otherwise the registry default (DEC-244).
     * Critical events cannot be switched off by an organization.
     *
     * @return EffectiveRule
     */
    private function effectiveRule(NotificationEventDefinition $definition): array
    {
        /** @var NotificationRule|null $row */
        $row = NotificationRule::query()->where('event_key', $definition->eventKey)->first();

        $critical = $definition->isCritical || ($row !== null && $row->is_critical);
        $enabled = $critical || ($row === null || $row->is_enabled);

        $channelKeys = $row !== null && $row->channels !== []
            ? $row->channels
            : $definition->defaultChannels;

        $resolvers = $row !== null && $row->recipient_resolvers !== []
            ? $row->recipient_resolvers
            : $definition->recipientResolverKeys;

        return [
            'enabled' => $enabled,
            'critical' => $critical,
            'channels' => $this->toChannels($channelKeys),
            'resolvers' => $resolvers,
            'quiet_hours_exempt' => $row !== null && $row->quiet_hours_exempt,
            'conditions' => is_array($row?->conditions) ? $row->conditions : [],
        ];
    }

    /**
     * @param  EffectiveRule  $rule
     * @param  array<string, mixed>  $context
     * @return list<NotificationChannel>
     */
    private function channelsFor(array $rule, array $context): array
    {
        if (isset($context['channels']) && is_array($context['channels'])) {
            return $this->toChannels($context['channels']);
        }

        return $rule['channels'];
    }

    /**
     * @param  EffectiveRule  $rule
     * @param  array<string, mixed>  $context
     * @return list<ResolvedRecipient>
     */
    private function recipientsFor(array $rule, object $event, array $context): array
    {
        if (isset($context['recipients']) && is_array($context['recipients'])) {
            $unique = [];
            foreach ($context['recipients'] as $recipient) {
                if ($recipient instanceof ResolvedRecipient) {
                    $unique[$recipient->identityKey()] ??= $recipient;
                }
            }

            return array_values($unique);
        }

        $resolverContext = $context;
        unset($resolverContext['recipients'], $resolverContext['channels']);

        return $this->resolvers->resolveAll($rule['resolvers'], $event, $resolverContext);
    }

    /**
     * @param  array<int|string, mixed>  $keys
     * @return list<NotificationChannel>
     */
    private function toChannels(array $keys): array
    {
        $channels = [];
        foreach ($keys as $key) {
            $channel = is_string($key) ? NotificationChannel::tryFrom($key) : ($key instanceof NotificationChannel ? $key : null);
            if ($channel !== null && $channel->isSupported() && ! in_array($channel, $channels, true)) {
                $channels[] = $channel;
            }
        }

        return $channels;
    }

    /**
     * Conditions are data: a map of field => expected value, or a list of
     * {field, operator (eq, neq, in, not_in, gt, gte, lt, lte), value}.
     *
     * @param  array<int|string, mixed>  $conditions
     * @param  array<string, mixed>  $payload
     */
    private function conditionsPass(array $conditions, array $payload): bool
    {
        foreach ($conditions as $field => $condition) {
            if (is_string($field)) {
                if (($payload[$field] ?? null) != $condition) {
                    return false;
                }

                continue;
            }

            if (! is_array($condition) || ! is_string($condition['field'] ?? null)) {
                continue;
            }

            $actual = $payload[$condition['field']] ?? null;
            $expected = $condition['value'] ?? null;

            $passes = match ((string) ($condition['operator'] ?? 'eq')) {
                'neq' => $actual != $expected,
                'in' => is_array($expected) && in_array($actual, $expected, false),
                'not_in' => is_array($expected) && ! in_array($actual, $expected, false),
                'gt' => is_numeric($actual) && is_numeric($expected) && $actual > $expected,
                'gte' => is_numeric($actual) && is_numeric($expected) && $actual >= $expected,
                'lt' => is_numeric($actual) && is_numeric($expected) && $actual < $expected,
                'lte' => is_numeric($actual) && is_numeric($expected) && $actual <= $expected,
                default => $actual == $expected,
            };

            if (! $passes) {
                return false;
            }
        }

        return true;
    }

    private function optedOut(int $userId, string $eventKey, NotificationChannel $channel): bool
    {
        return NotificationPreference::query()
            ->where('user_id', $userId)
            ->where('event_key', $eventKey)
            ->where('channel', $channel->value)
            ->where('is_enabled', false)
            ->exists();
    }

    private function localeFor(ResolvedRecipient $recipient, int $organizationId): string
    {
        $locale = $recipient->locale ?? $this->tenants->defaultLocale($organizationId);

        return str_starts_with(mb_strtolower($locale), 'ur') ? 'ur' : 'en';
    }

    /**
     * Organization customization (institution-specific first) or the registry default.
     *
     * @return array{0: array{subject?: string|null, title?: string|null, body: string, url?: string|null}|null, 1: int|null}
     */
    private function templateFor(
        NotificationEventDefinition $definition,
        NotificationChannel $channel,
        string $locale,
        ?int $institutionId,
    ): array {
        /** @var NotificationTemplate|null $custom */
        $custom = NotificationTemplate::query()
            ->where('event_key', $definition->eventKey)
            ->where('channel', $channel->value)
            ->where('locale', $locale)
            ->where('is_active', true)
            ->whereIn('institution_key', array_values(array_unique([$institutionId ?? 0, 0])))
            ->orderByDesc('institution_key')
            ->first();

        if ($custom !== null) {
            $default = $definition->template($channel, $locale);

            return [[
                'subject' => $custom->subject,
                'body' => $custom->body,
                'url' => $default['url'] ?? null,
            ], (int) $custom->id];
        }

        return [$definition->template($channel, $locale), null];
    }

    /**
     * @return array<string, string>
     */
    private function globalPlaceholders(int $organizationId, string $locale): array
    {
        $organization = $this->tenants->organization($organizationId);
        $name = $organization !== null ? $organization->display_name : '';
        if ($locale === 'ur' && is_string($organization?->display_name_ur) && $organization->display_name_ur !== '') {
            $name = $organization->display_name_ur;
        }

        return [
            'product' => (string) config('darsora.product_name', 'Darsora'),
            'organization_name' => (string) $name,
        ];
    }

    private function positiveInt(mixed $value): ?int
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }
}
