<?php

declare(strict_types=1);

namespace Modules\Notification\Data;

/**
 * Result of one SendDispatch run: finished (sent, delivered or failed) or retry after a delay.
 */
final readonly class SendOutcome
{
    private function __construct(
        public bool $retry,
        public int $delaySeconds,
    ) {}

    public static function done(): self
    {
        return new self(false, 0);
    }

    public static function retryIn(int $seconds): self
    {
        return new self(true, max(0, $seconds));
    }
}
