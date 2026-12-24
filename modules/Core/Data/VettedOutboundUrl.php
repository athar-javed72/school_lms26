<?php

declare(strict_types=1);

namespace Modules\Core\Data;

final readonly class VettedOutboundUrl
{
    public function __construct(
        public string $url,
        public string $scheme,
        public string $host,
        public int $port,
        public string $resolvedIp,
    ) {}

    /**
     * Entry for cURL CURLOPT_RESOLVE (pins hostname:port to the vetted IP to prevent DNS rebinding).
     */
    public function curlResolveEntry(): string
    {
        $formattedIp = str_contains($this->resolvedIp, ':')
            ? "[{$this->resolvedIp}]"
            : $this->resolvedIp;

        return "{$this->host}:{$this->port}:{$formattedIp}";
    }
}
