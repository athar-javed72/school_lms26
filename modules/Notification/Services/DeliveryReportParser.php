<?php

declare(strict_types=1);

namespace Modules\Notification\Services;

use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Modules\Notification\Models\NotificationProvider;

/**
 * Normalizes aggregator delivery reports. Each provider may describe its format under "dlr"
 * in its credentials JSON:
 *
 * "dlr": {"token": "...", "message_id_field": "msgid", "status_field": "status",
 *         "delivered_values": ["DELIVRD"], "failed_values": ["UNDELIV", "REJECTD", "EXPIRED"],
 *         "cost_field": "cost", "error_field": "err"}
 */
final class DeliveryReportParser
{
    private const DEFAULT_ID_FIELDS = ['message_id', 'messageId', 'msgid', 'msg_id', 'id', 'reference'];

    private const DEFAULT_STATUS_FIELDS = ['status', 'dlr_status', 'stat', 'state', 'delivery_status'];

    private const DEFAULT_DELIVERED = ['delivered', 'delivrd', 'success', 'successful', 'ok'];

    private const DEFAULT_FAILED = ['failed', 'undeliv', 'undelivered', 'rejectd', 'rejected', 'expired', 'error'];

    /**
     * Constant-time check of the per-provider delivery report token.
     */
    public function verifyToken(NotificationProvider $provider, string $token): bool
    {
        $expected = $this->dlrConfig($provider)['token'] ?? null;

        return is_string($expected) && $expected !== '' && $token !== '' && hash_equals($expected, $token);
    }

    /**
     * @return array<string, mixed>
     */
    public function decodePayload(string $payload): array
    {
        $json = json_decode($payload, true);
        if (is_array($json)) {
            return $json;
        }

        parse_str($payload, $form);

        /** @var array<string, mixed> $form */
        return $form;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  Collection<int, NotificationProvider>  $providers
     * @return array{message_id: string, delivered: bool|null, cost: float|null, error: string|null, provider_id: int|null}|null
     */
    public function parse(array $payload, Collection $providers): ?array
    {
        foreach ($providers as $provider) {
            $config = $this->dlrConfig($provider);
            if ($config === []) {
                continue;
            }

            $report = $this->extract($payload, $config);
            if ($report !== null) {
                return [...$report, 'provider_id' => (int) $provider->id];
            }
        }

        $report = $this->extract($payload, []);

        return $report !== null ? [...$report, 'provider_id' => null] : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $config
     * @return array{message_id: string, delivered: bool|null, cost: float|null, error: string|null}|null
     */
    private function extract(array $payload, array $config): ?array
    {
        $idFields = is_string($config['message_id_field'] ?? null) ? [$config['message_id_field']] : self::DEFAULT_ID_FIELDS;
        $messageId = $this->first($payload, $idFields);
        if ($messageId === null) {
            return null;
        }

        $statusFields = is_string($config['status_field'] ?? null) ? [$config['status_field']] : self::DEFAULT_STATUS_FIELDS;
        $status = $this->first($payload, $statusFields);

        $delivered = $this->lowerList($config['delivered_values'] ?? null) ?? self::DEFAULT_DELIVERED;
        $failed = $this->lowerList($config['failed_values'] ?? null) ?? self::DEFAULT_FAILED;

        $state = null;
        if ($status !== null) {
            $normalized = mb_strtolower($status);
            $state = in_array($normalized, $delivered, true) ? true : (in_array($normalized, $failed, true) ? false : null);
        }

        $cost = is_string($config['cost_field'] ?? null) ? Arr::get($payload, $config['cost_field']) : ($payload['cost'] ?? null);
        $error = is_string($config['error_field'] ?? null) ? Arr::get($payload, $config['error_field']) : ($payload['error'] ?? null);

        return [
            'message_id' => mb_substr($messageId, 0, 100),
            'delivered' => $state,
            'cost' => is_numeric($cost) ? (float) $cost : null,
            'error' => is_scalar($error) && (string) $error !== '' ? mb_substr((string) $error, 0, 500) : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $fields
     */
    private function first(array $payload, array $fields): ?string
    {
        foreach ($fields as $field) {
            $value = Arr::get($payload, $field);
            if (is_scalar($value) && (string) $value !== '') {
                return (string) $value;
            }
        }

        return null;
    }

    /**
     * @return list<string>|null
     */
    private function lowerList(mixed $values): ?array
    {
        if (! is_array($values) || $values === []) {
            return null;
        }

        return array_values(array_map(
            static fn (mixed $value): string => mb_strtolower(is_scalar($value) ? (string) $value : ''),
            $values,
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function dlrConfig(NotificationProvider $provider): array
    {
        $credentials = $provider->credentials;
        $dlr = $credentials['dlr'] ?? null;

        return is_array($dlr) ? $dlr : [];
    }
}
