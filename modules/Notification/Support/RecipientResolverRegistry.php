<?php

declare(strict_types=1);

namespace Modules\Notification\Support;

use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Modules\Notification\Contracts\RecipientResolver;
use Modules\Notification\Data\ResolvedRecipient;

final class RecipientResolverRegistry
{
    /** @var array<string, RecipientResolver> */
    private array $resolvers = [];

    public function register(RecipientResolver $resolver): void
    {
        $key = $resolver->key();
        if ($key === '') {
            throw new InvalidArgumentException('Recipient resolver key must not be empty.');
        }

        $this->resolvers[$key] = $resolver;
    }

    public function has(string $key): bool
    {
        return isset($this->resolvers[$key]);
    }

    public function get(string $key): RecipientResolver
    {
        if (! isset($this->resolvers[$key])) {
            throw new InvalidArgumentException("Recipient resolver [{$key}] is not registered.");
        }

        return $this->resolvers[$key];
    }

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        return array_keys($this->resolvers);
    }

    /**
     * Run every resolver entry and collapse duplicates so one person gets one message per channel.
     * Entries are resolver keys or ['key' => ..., 'config' => [...]]; unknown keys are skipped
     * (resolvers from modules not yet installed).
     *
     * @param  list<string|array<string, mixed>>  $entries
     * @param  array<string, mixed>  $context
     * @return list<ResolvedRecipient>
     */
    public function resolveAll(array $entries, object $event, array $context): array
    {
        $unique = [];

        foreach ($entries as $entry) {
            [$key, $config] = $this->parseEntry($entry);
            if ($key === null) {
                continue;
            }

            if (! $this->has($key)) {
                Log::warning('Notification recipient resolver is not registered.', ['resolver' => $key]);

                continue;
            }

            $recipients = $this->resolvers[$key]->resolve($event, [...$context, 'resolver_config' => $config]);
            foreach ($recipients as $recipient) {
                $unique[$recipient->identityKey()] ??= $recipient;
            }
        }

        return array_values($unique);
    }

    /**
     * @return array{0: string|null, 1: array<string, mixed>}
     */
    private function parseEntry(mixed $entry): array
    {
        if (is_string($entry) && $entry !== '') {
            return [$entry, []];
        }

        if (is_array($entry) && isset($entry['key']) && is_string($entry['key']) && $entry['key'] !== '') {
            /** @var array<string, mixed> $config */
            $config = is_array($entry['config'] ?? null) ? $entry['config'] : [];

            return [$entry['key'], $config];
        }

        return [null, []];
    }
}
