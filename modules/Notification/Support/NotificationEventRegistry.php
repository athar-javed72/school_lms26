<?php

declare(strict_types=1);

namespace Modules\Notification\Support;

use InvalidArgumentException;
use Modules\Notification\Data\NotificationEventDefinition;

final class NotificationEventRegistry
{
    /** @var array<string, NotificationEventDefinition> */
    private array $definitions = [];

    /** @var array<class-string, list<string>> */
    private array $keysByClass = [];

    public function register(NotificationEventDefinition $definition): void
    {
        if (isset($this->definitions[$definition->eventKey])) {
            throw new InvalidArgumentException("Notification event [{$definition->eventKey}] is already registered.");
        }

        $this->definitions[$definition->eventKey] = $definition;

        foreach ($definition->eventClasses as $class) {
            $this->keysByClass[$class] ??= [];
            $this->keysByClass[$class][] = $definition->eventKey;
        }
    }

    public function has(string $eventKey): bool
    {
        return isset($this->definitions[$eventKey]);
    }

    public function get(string $eventKey): NotificationEventDefinition
    {
        if (! isset($this->definitions[$eventKey])) {
            throw new InvalidArgumentException("Notification event [{$eventKey}] is not registered.");
        }

        return $this->definitions[$eventKey];
    }

    public function find(string $eventKey): ?NotificationEventDefinition
    {
        return $this->definitions[$eventKey] ?? null;
    }

    /**
     * @return array<string, NotificationEventDefinition>
     */
    public function all(): array
    {
        return $this->definitions;
    }

    /**
     * @return list<NotificationEventDefinition>
     */
    public function forEventClass(string $class): array
    {
        $definitions = [];
        foreach ($this->keysByClass[$class] ?? [] as $key) {
            $definitions[] = $this->definitions[$key];
        }

        return $definitions;
    }

    /**
     * @return list<class-string>
     */
    public function eventClasses(): array
    {
        return array_keys($this->keysByClass);
    }
}
