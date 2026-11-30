<?php

declare(strict_types=1);

namespace Modules\Core\Http;

use Illuminate\Http\Request;

final class CspNonce
{
    public const REQUEST_ATTRIBUTE = 'csp_nonce';

    private ?string $fallbackNonce = null;

    public function current(?Request $request = null): string
    {
        $resolvedRequest = $request ?? (app()->bound('request') ? app('request') : null);

        if ($resolvedRequest instanceof Request) {
            $existing = $resolvedRequest->attributes->get(self::REQUEST_ATTRIBUTE);
            if (is_string($existing) && $existing !== '') {
                return $existing;
            }

            $nonce = $this->generate();
            $resolvedRequest->attributes->set(self::REQUEST_ATTRIBUTE, $nonce);

            return $nonce;
        }

        if ($this->fallbackNonce === null) {
            $this->fallbackNonce = $this->generate();
        }

        return $this->fallbackNonce;
    }

    public function reset(): void
    {
        $this->fallbackNonce = null;
    }

    private function generate(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
    }
}
