<?php

declare(strict_types=1);

namespace Modules\Notification\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Models\User;
use Modules\Notification\Models\NotificationRule;
use Modules\Notification\Services\RuleCatalog;
use Modules\Notification\Support\NotificationEventRegistry;
use Modules\Notification\Support\RecipientResolverRegistry;

/**
 * SCR-NTF-005: organization override of an event's default rule (DEC-244). Critical events stay on;
 * the quiet-hours exemption applies to non-critical events only. Audited through the Auditable model.
 */
final class UpdateNotificationRule
{
    /** Extra recipient group an organization may add to any event. */
    public const OPTIONAL_RESOLVERS = ['organization_owners'];

    public function __construct(
        private readonly NotificationEventRegistry $events,
        private readonly RecipientResolverRegistry $resolvers,
        private readonly RuleCatalog $catalog,
    ) {}

    /**
     * @param  list<string>  $channels
     * @param  list<string>  $resolverKeys
     */
    public function execute(
        User $actor,
        string $eventKey,
        bool $enabled,
        array $channels,
        array $resolverKeys,
        bool $quietHoursExempt,
    ): NotificationRule {
        $definition = $this->events->find($eventKey);
        if ($definition === null) {
            throw new DomainRuleViolation(
                errorCode: 'notification.event_not_found',
                translationKey: 'notification::errors.event_not_found',
            );
        }

        if ($definition->recipientResolverKeys === []) {
            throw new DomainRuleViolation(
                errorCode: 'notification.rule_not_editable',
                translationKey: 'notification::errors.rule_not_editable',
            );
        }

        $allowedChannels = $this->catalog->templatedChannels($definition);
        $channels = array_values(array_unique(array_filter(
            $channels,
            static fn (string $channel): bool => in_array($channel, $allowedChannels, true),
        )));

        if ($channels === []) {
            throw new DomainRuleViolation(
                errorCode: 'notification.rule_channels_required',
                translationKey: 'notification::errors.rule_channels_required',
            );
        }

        /** @var NotificationRule|null $current */
        $current = NotificationRule::query()->where('event_key', $eventKey)->first();
        $entries = $this->resolverEntries($definition->recipientResolverKeys, $current->recipient_resolvers ?? [], $resolverKeys);

        if ($entries === []) {
            throw new DomainRuleViolation(
                errorCode: 'notification.rule_recipients_required',
                translationKey: 'notification::errors.rule_recipients_required',
            );
        }

        $critical = $definition->isCritical || ($current->is_critical ?? false);

        return DB::transaction(function () use ($actor, $eventKey, $critical, $enabled, $channels, $entries, $quietHoursExempt): NotificationRule {
            /** @var NotificationRule|null $row */
            $row = NotificationRule::query()->where('event_key', $eventKey)->lockForUpdate()->first();

            $attributes = [
                'channels' => $channels,
                'recipient_resolvers' => $entries,
                'is_enabled' => $critical || $enabled,
                'quiet_hours_exempt' => ! $critical && $quietHoursExempt,
                'updated_by' => $actor->id,
            ];

            if ($row === null) {
                /** @var NotificationRule $created */
                $created = NotificationRule::query()->create([
                    ...$attributes,
                    'event_key' => $eventKey,
                    'is_critical' => false,
                    'conditions' => null,
                    'created_by' => $actor->id,
                ]);

                return $created;
            }

            $row->fill($attributes)->save();

            return $row;
        });
    }

    /**
     * Resolver keys the rules screen offers for an event: its defaults, anything already on the
     * organization row, and the optional extra groups.
     *
     * @param  list<string|array<string, mixed>>  $defaults
     * @param  list<string|array<string, mixed>>  $current
     * @return list<string>
     */
    public function candidateKeys(array $defaults, array $current): array
    {
        if ($defaults === []) {
            return [];
        }

        $keys = array_values(array_unique([
            ...$this->catalog->resolverKeys($defaults),
            ...$this->catalog->resolverKeys($current),
            ...self::OPTIONAL_RESOLVERS,
        ]));

        return array_values(array_filter($keys, fn (string $key): bool => $this->resolvers->has($key)));
    }

    /**
     * Selected keys keep any resolver config from the current row or the registry default.
     *
     * @param  list<string|array<string, mixed>>  $defaults
     * @param  list<string|array<string, mixed>>  $current
     * @param  list<string>  $selected
     * @return list<string|array<string, mixed>>
     */
    private function resolverEntries(array $defaults, array $current, array $selected): array
    {
        $candidates = $this->candidateKeys($defaults, $current);

        $configured = [];
        foreach ([...$defaults, ...$current] as $entry) {
            if (is_array($entry) && is_string($entry['key'] ?? null)) {
                $configured[$entry['key']] = $entry;
            }
        }

        $entries = [];
        foreach (array_values(array_unique($selected)) as $key) {
            if (in_array($key, $candidates, true)) {
                $entries[] = $configured[$key] ?? $key;
            }
        }

        return $entries;
    }
}
