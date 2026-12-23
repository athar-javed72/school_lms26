<?php

declare(strict_types=1);

namespace Modules\Notification\Data;

use InvalidArgumentException;
use Modules\Notification\Enums\NotificationChannel;

/**
 * Registry entry for one notification event (DEC-244): default rule plus English and Urdu templates.
 *
 * @phpstan-type TemplateText array{subject?: string|null, title?: string|null, body: string, url?: string|null}
 * @phpstan-type ResolverEntry string|array{key: string, config?: array<string, mixed>}
 */
final readonly class NotificationEventDefinition
{
    /**
     * @param  class-string|null  $eventClass  Primary domain event class
     * @param  array<string, string>  $placeholders  Placeholder name => sample value
     * @param  list<ResolverEntry>  $recipientResolverKeys
     * @param  list<string>  $defaultChannels
     * @param  array<string, array<string, TemplateText>>  $templates  channel => locale => text
     * @param  list<class-string>  $eventClasses  Every domain event class mapped to this key (includes $eventClass)
     * @param  list<string>  $sensitivePlaceholders  Rendered into the sent message but masked in the stored snapshot
     */
    public function __construct(
        public string $eventKey,
        public ?string $eventClass,
        public array $placeholders,
        public array $recipientResolverKeys,
        public array $defaultChannels,
        public bool $isCritical = false,
        public bool $isUrgent = false,
        public bool $isIdentityCritical = false,
        public array $templates = [],
        public array $eventClasses = [],
        public array $sensitivePlaceholders = [],
        public string $module = '',
    ) {
        if (preg_match('/^[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*$/', $eventKey) !== 1) {
            throw new InvalidArgumentException("Notification event key [{$eventKey}] must be {module}.{event_snake}.");
        }

        foreach ($defaultChannels as $channel) {
            if (NotificationChannel::tryFrom($channel) === null) {
                throw new InvalidArgumentException("Notification event [{$eventKey}] uses unknown channel [{$channel}].");
            }
        }
    }

    /**
     * Build from a Definitions/NotificationEvents.php array entry.
     *
     * @param  array<string, mixed>  $entry
     */
    public static function fromArray(array $entry, string $module = ''): self
    {
        $key = $entry['key'] ?? null;
        if (! is_string($key) || $key === '') {
            throw new InvalidArgumentException('Notification event definition requires a key.');
        }

        $classes = [];
        $primary = $entry['event_class'] ?? null;
        if (is_string($primary) && $primary !== '') {
            $classes[] = $primary;
        } else {
            $primary = null;
        }

        foreach ((array) ($entry['event_classes'] ?? []) as $class) {
            if (is_string($class) && $class !== '' && ! in_array($class, $classes, true)) {
                $classes[] = $class;
            }
        }

        if ($primary === null && $classes !== []) {
            $primary = $classes[0];
        }

        /** @var array<string, string> $placeholders */
        $placeholders = [];
        foreach ((array) ($entry['placeholders'] ?? []) as $name => $sample) {
            if (is_string($name)) {
                $placeholders[$name] = is_scalar($sample) ? (string) $sample : '';
            }
        }

        /** @var list<ResolverEntry> $resolvers */
        $resolvers = array_values(array_filter(
            (array) ($entry['recipients'] ?? []),
            static fn (mixed $item): bool => is_string($item) || (is_array($item) && isset($item['key'])),
        ));

        /** @var list<string> $channels */
        $channels = array_values(array_filter((array) ($entry['channels'] ?? []), 'is_string'));

        /** @var list<string> $sensitive */
        $sensitive = array_values(array_filter((array) ($entry['sensitive_placeholders'] ?? []), 'is_string'));

        /** @var array<string, array<string, TemplateText>> $templates */
        $templates = is_array($entry['templates'] ?? null) ? $entry['templates'] : [];

        return new self(
            eventKey: $key,
            eventClass: $primary,
            placeholders: $placeholders,
            recipientResolverKeys: $resolvers,
            defaultChannels: $channels,
            isCritical: (bool) ($entry['critical'] ?? false),
            isUrgent: (bool) ($entry['urgent'] ?? false),
            isIdentityCritical: (bool) ($entry['identity_critical'] ?? false),
            templates: $templates,
            eventClasses: $classes,
            sensitivePlaceholders: $sensitive,
            module: $module !== '' ? $module : (string) strstr($key, '.', true),
        );
    }

    /**
     * Code-default template for the channel and locale; Urdu falls back to English when missing.
     *
     * @return TemplateText|null
     */
    public function template(NotificationChannel|string $channel, string $locale): ?array
    {
        $channelKey = $channel instanceof NotificationChannel ? $channel->value : $channel;
        $byLocale = $this->templates[$channelKey] ?? null;
        if (! is_array($byLocale)) {
            return null;
        }

        /** @var mixed $template */
        $template = $byLocale[$locale] ?? $byLocale['en'] ?? null;

        return is_array($template) ? $template : null;
    }

    public function handlesClass(string $class): bool
    {
        return in_array($class, $this->eventClasses, true);
    }

    /**
     * Urgent identity messages (OTP, reset, invitation) travel on the critical queue.
     */
    public function usesCriticalQueue(): bool
    {
        return $this->isUrgent && $this->isIdentityCritical;
    }
}
