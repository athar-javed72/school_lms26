<?php

declare(strict_types=1);

namespace Modules\Platform\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Modules\Core\Contracts\ImpersonationHandoff;
use Modules\Platform\Models\OrganizationDomain;
use Modules\Platform\Models\SupportAccessGrant;

final class ImpersonationToken implements ImpersonationHandoff
{
    public function issue(SupportAccessGrant $grant, int $impersonatorId): string
    {
        $token = Str::random(64);
        Cache::put($this->key($token), [
            'grant_id' => (int) $grant->id,
            'impersonator_id' => $impersonatorId,
            'target_user_id' => (int) $grant->target_user_id,
            'organization_id' => (int) $grant->organization_id,
        ], now()->addMinutes(5));

        $domain = OrganizationDomain::query()
            ->where('organization_id', $grant->organization_id)
            ->where('is_primary', true)
            ->value('domain');

        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME);
        $scheme = is_string($scheme) && $scheme !== '' ? $scheme : 'http';
        $root = $scheme.'://'.(is_string($domain) ? $domain : 'localhost');
        $previous = (string) config('app.url');

        URL::forceRootUrl($root);

        try {
            return URL::temporarySignedRoute(
                'auth.impersonate.consume',
                now()->addMinutes(5),
                ['token' => $token],
            );
        } finally {
            URL::forceRootUrl($previous);
        }
    }

    /**
     * @return array{grant_id: int, impersonator_id: int, target_user_id: int, organization_id: int}|null
     */
    public function pull(string $token): ?array
    {
        $payload = Cache::pull($this->key($token));
        if (! is_array($payload)) {
            return null;
        }

        foreach (['grant_id', 'impersonator_id', 'target_user_id', 'organization_id'] as $key) {
            if (! isset($payload[$key]) || ! is_numeric($payload[$key])) {
                return null;
            }
        }

        return [
            'grant_id' => (int) $payload['grant_id'],
            'impersonator_id' => (int) $payload['impersonator_id'],
            'target_user_id' => (int) $payload['target_user_id'],
            'organization_id' => (int) $payload['organization_id'],
        ];
    }

    private function key(string $token): string
    {
        return 'impersonation:'.hash('sha256', $token);
    }
}
