<?php

declare(strict_types=1);

namespace Modules\Notification\Services;

use Modules\Core\Tenancy\Tenancy;
use Modules\Notification\Data\NotificationEventDefinition;
use Modules\Notification\Enums\NotificationChannel;
use Modules\Notification\Models\NotificationRule;
use Modules\Notification\Support\NotificationEventRegistry;

/**
 * Screen-side view of the effective rule per event (organization row or registry default, DEC-244),
 * mirroring the dispatcher's precedence so the rules and preferences screens show what will happen.
 *
 * @phpstan-type RuleView array{
 *     enabled: bool,
 *     critical: bool,
 *     channels: list<string>,
 *     resolvers: list<string|array<string, mixed>>,
 *     quiet_hours_exempt: bool,
 *     customized: bool
 * }
 */
final class RuleCatalog
{
    public function __construct(
        private readonly NotificationEventRegistry $events,
    ) {}

    /**
     * @return array<string, NotificationEventDefinition> sorted by module, then key
     */
    public function definitions(): array
    {
        $definitions = $this->events->all();
        uksort($definitions, static function (string $a, string $b) use ($definitions): int {
            return [$definitions[$a]->module, $a] <=> [$definitions[$b]->module, $b];
        });

        return $definitions;
    }

    /**
     * Organization rule rows; none outside an organization context (platform portal).
     *
     * @return array<string, NotificationRule>
     */
    public function rows(): array
    {
        if (! Tenancy::current()->hasOrganization()) {
            return [];
        }

        /** @var array<string, NotificationRule> $rows */
        $rows = NotificationRule::query()->get()->keyBy('event_key')->all();

        return $rows;
    }

    /**
     * @return RuleView
     */
    public function effective(NotificationEventDefinition $definition, ?NotificationRule $row): array
    {
        $critical = $definition->isCritical || ($row->is_critical ?? false);

        $channels = $row !== null && $row->channels !== []
            ? $row->channels
            : $definition->defaultChannels;

        $resolvers = $row !== null && $row->recipient_resolvers !== []
            ? $row->recipient_resolvers
            : $definition->recipientResolverKeys;

        return [
            'enabled' => $critical || ($row->is_enabled ?? true),
            'critical' => $critical,
            'channels' => $this->supportedChannels($channels),
            'resolvers' => $resolvers,
            'quiet_hours_exempt' => (bool) ($row->quiet_hours_exempt ?? false),
            'customized' => $row !== null,
        ];
    }

    /**
     * @param  list<string|array<string, mixed>>  $entries
     * @return list<string>
     */
    public function resolverKeys(array $entries): array
    {
        $keys = [];
        foreach ($entries as $entry) {
            $key = is_string($entry) ? $entry : (is_string($entry['key'] ?? null) ? $entry['key'] : null);
            if ($key !== null && $key !== '' && ! in_array($key, $keys, true)) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * Channels an event can be routed to on the rules screen: every supported channel that has a template.
     *
     * @return list<string>
     */
    public function templatedChannels(NotificationEventDefinition $definition): array
    {
        $channels = [];
        foreach (NotificationChannel::supported() as $channel) {
            if ($definition->template($channel, 'en') !== null) {
                $channels[] = $channel->value;
            }
        }

        return $channels;
    }

    /**
     * @param  array<int|string, mixed>  $values
     * @return list<string>
     */
    private function supportedChannels(array $values): array
    {
        $channels = [];
        foreach ($values as $value) {
            $channel = is_string($value) ? NotificationChannel::tryFrom($value) : null;
            if ($channel !== null && $channel->isSupported() && ! in_array($channel->value, $channels, true)) {
                $channels[] = $channel->value;
            }
        }

        return $channels;
    }
}
