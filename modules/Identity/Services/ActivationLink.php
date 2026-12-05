<?php

declare(strict_types=1);

namespace Modules\Identity\Services;

use Modules\Core\Contracts\TenantHostResolver;
use Modules\Identity\Models\User;

final class ActivationLink
{
    public function __construct(
        private readonly TenantHostResolver $hosts,
    ) {}

    public function forUser(?User $user): ?string
    {
        if ($user === null || $user->organization_id === null) {
            return null;
        }

        $host = $this->hosts->primaryHost((int) $user->organization_id);
        if ($host === null) {
            return null;
        }

        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME);
        $scheme = is_string($scheme) && $scheme !== '' ? $scheme : 'http';
        $port = parse_url((string) config('app.url'), PHP_URL_PORT);
        $portSuffix = is_int($port) && ! in_array($port, [80, 443], true) ? ':'.$port : '';

        return $scheme.'://'.$host.$portSuffix.'/otp';
    }
}
