<?php

declare(strict_types=1);

namespace Modules\Core\Data;

use Modules\Core\Enums\LoginEventType;

final readonly class LoginEventEntry
{
    public function __construct(
        public LoginEventType $event,
        public ?int $organizationId = null,
        public ?int $userId = null,
        public ?string $identifier = null,
        public ?string $portal = null,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
