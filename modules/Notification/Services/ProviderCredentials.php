<?php

declare(strict_types=1);

namespace Modules\Notification\Services;

/**
 * Write-only handling of provider credentials: they are never echoed back to a screen,
 * blank values on update keep the stored secret, and only key names are shown.
 */
final class ProviderCredentials
{
    /**
     * Blank strings and nulls in $incoming keep the value already stored under the same path.
     *
     * @param  array<string, mixed>  $incoming
     * @param  array<string, mixed>  $existing
     * @return array<string, mixed>
     */
    public function mergeKeepingBlanks(array $incoming, array $existing): array
    {
        $merged = $existing;

        foreach ($incoming as $key => $value) {
            if (is_array($value) && is_array($existing[$key] ?? null) && ! array_is_list($value)) {
                /** @var array<string, mixed> $value */
                /** @var array<string, mixed> $current */
                $current = $existing[$key];
                $merged[$key] = $this->mergeKeepingBlanks($value, $current);

                continue;
            }

            if (($value === null || $value === '') && array_key_exists($key, $existing)) {
                continue;
            }

            $merged[$key] = $value;
        }

        return $merged;
    }

    /**
     * Top-level key names only, so a screen can show what is configured without any value.
     *
     * @param  array<string, mixed>  $credentials
     * @return list<string>
     */
    public function configuredKeys(array $credentials): array
    {
        $keys = array_keys(array_filter(
            $credentials,
            static fn (mixed $value): bool => $value !== null && $value !== '' && $value !== [],
        ));
        sort($keys);

        return array_map('strval', $keys);
    }

    /**
     * Delivery report tokens a provider accepts: credentials.webhook_token, credentials.dlr.token
     * (the DeliveryReportParser format) or credentials.token.
     *
     * @param  array<string, mixed>  $credentials
     * @return list<string>
     */
    public function webhookTokens(array $credentials): array
    {
        $dlr = is_array($credentials['dlr'] ?? null) ? $credentials['dlr'] : [];

        $tokens = [];
        foreach ([$credentials['webhook_token'] ?? null, $dlr['token'] ?? null, $credentials['token'] ?? null] as $candidate) {
            if (is_string($candidate) && $candidate !== '' && ! in_array($candidate, $tokens, true)) {
                $tokens[] = $candidate;
            }
        }

        return $tokens;
    }

    /**
     * Constant-time match of a presented token against the provider's tokens.
     *
     * @param  array<string, mixed>  $credentials
     */
    public function acceptsToken(array $credentials, string $token): bool
    {
        if ($token === '') {
            return false;
        }

        $accepted = false;
        foreach ($this->webhookTokens($credentials) as $expected) {
            $accepted = hash_equals($expected, $token) || $accepted;
        }

        return $accepted;
    }
}
