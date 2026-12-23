<?php

declare(strict_types=1);

namespace Modules\Notification\Data;

use Modules\Notification\Contracts\SmsGateway;

/**
 * One SMS route in send priority. providerId is null for the platform fallback (DEC-243)
 * and for the container default used in local and testing.
 */
final readonly class SmsGatewayCandidate
{
    public function __construct(
        public SmsGateway $gateway,
        public ?int $providerId,
        public string $label,
        public ?int $rateLimitPerMinute = null,
    ) {}

    public function attemptKey(): int
    {
        return $this->providerId ?? 0;
    }

    public function limiterKey(int $organizationId): string
    {
        $target = $this->providerId !== null ? "id:{$this->providerId}" : "label:{$this->label}";

        return "org:{$organizationId}:notification:provider:{$target}:v1";
    }
}
