<?php

declare(strict_types=1);

namespace Modules\Notification\Data;

/**
 * Event stand-in handed to recipient resolvers when a message is dispatched by event key
 * (OTP and other identity paths) rather than by a domain event.
 */
final readonly class ImperativeNotification
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public string $eventKey,
        public array $payload,
        public ?object $source = null,
        public ?int $organizationId = null,
        public ?int $userId = null,
        public ?int $branchId = null,
    ) {}
}
