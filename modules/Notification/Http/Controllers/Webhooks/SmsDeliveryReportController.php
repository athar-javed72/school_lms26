<?php

declare(strict_types=1);

namespace Modules\Notification\Http\Controllers\Webhooks;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Modules\Core\Enums\WebhookReceiptStatus;
use Modules\Core\Models\WebhookReceipt;
use Modules\Notification\Enums\NotificationChannel;
use Modules\Notification\Jobs\ProcessDeliveryReport;
use Modules\Notification\Models\NotificationProvider;
use Modules\Notification\Services\ProviderCredentials;
use Modules\Notification\Services\TenantRunner;
use Modules\Organization\Models\Organization;

/**
 * SMS delivery reports (DLR). Every call is stored as a webhook receipt first, then the presented
 * token is matched against the organization's SMS providers; only verified receipts are queued for
 * processing. The token is never stored with the receipt.
 */
final class SmsDeliveryReportController
{
    public const PROVIDER = 'sms_dlr';

    private const TOKEN_FIELDS = ['token', 'webhook_token'];

    private const TOKEN_HEADERS = ['X-Webhook-Token', 'X-Dlr-Token'];

    private const REDACTED_HEADERS = ['authorization', 'cookie', 'x-webhook-token', 'x-dlr-token', 'x-api-key'];

    public function __invoke(
        Request $request,
        string $organization_uuid,
        ProviderCredentials $credentials,
        TenantRunner $tenants,
    ): JsonResponse {
        $organization = Str::isUlid($organization_uuid) || Str::isUuid($organization_uuid)
            ? Organization::query()->where('uuid', $organization_uuid)->first()
            : null;

        $receipt = $this->store($request, $organization !== null ? (int) $organization->id : null);

        if ($organization === null) {
            $this->reject($receipt, 'Unknown organization.');

            return response()->json(['status' => 'not_found'], 404);
        }

        $token = $this->presentedToken($request);
        if ($token === '') {
            $this->reject($receipt, 'Missing delivery report token.');

            return response()->json(['status' => 'unauthorized'], 401);
        }

        $organizationId = (int) $organization->id;

        /** @var int|null $providerId */
        $providerId = $tenants->run($organizationId, static function () use ($credentials, $token): ?int {
            $providers = NotificationProvider::query()
                ->where('channel', NotificationChannel::Sms->value)
                ->get();

            foreach ($providers as $provider) {
                if ($credentials->acceptsToken($provider->credentials, $token)) {
                    return (int) $provider->id;
                }
            }

            return null;
        });

        if ($providerId === null) {
            $this->reject($receipt, 'Invalid delivery report token.');

            return response()->json(['status' => 'forbidden'], 403);
        }

        $receipt->forceFill(['signature_valid' => true])->save();

        ProcessDeliveryReport::dispatch($organizationId, (int) $receipt->id, $providerId);

        return response()->json(['status' => 'accepted']);
    }

    private function store(Request $request, ?int $organizationId): WebhookReceipt
    {
        $data = Arr::except($request->all(), self::TOKEN_FIELDS);
        $payload = $data !== [] ? (string) json_encode($data, JSON_UNESCAPED_UNICODE) : (string) $request->getContent();

        /** @var WebhookReceipt $receipt */
        $receipt = WebhookReceipt::query()->create([
            'organization_id' => $organizationId,
            'provider' => self::PROVIDER,
            'endpoint' => Str::limit('/'.ltrim($request->path(), '/'), 150, ''),
            'headers' => $this->headers($request),
            'payload' => $payload,
            'signature_valid' => null,
            'status' => WebhookReceiptStatus::Received->value,
            'attempts' => 0,
            'created_at' => now(),
        ]);

        return $receipt;
    }

    private function reject(WebhookReceipt $receipt, string $error): void
    {
        $receipt->forceFill([
            'signature_valid' => false,
            'status' => WebhookReceiptStatus::Rejected->value,
            'error' => $error,
        ])->save();
    }

    private function presentedToken(Request $request): string
    {
        foreach (self::TOKEN_HEADERS as $header) {
            $value = $request->header($header);
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        foreach (self::TOKEN_FIELDS as $field) {
            $value = $request->query($field) ?? $request->input($field);
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return '';
    }

    /**
     * @return array<string, string>
     */
    private function headers(Request $request): array
    {
        $headers = [];
        foreach ($request->headers->all() as $name => $values) {
            $name = strtolower((string) $name);
            $headers[$name] = in_array($name, self::REDACTED_HEADERS, true)
                ? '[redacted]'
                : Str::limit(implode(', ', array_map('strval', (array) $values)), 500, '');
        }

        return $headers;
    }
}
