<?php

declare(strict_types=1);

namespace Modules\Notification\Adapters;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Services\OutboundUrlGuard;
use Modules\Notification\Contracts\SmsGateway;
use Modules\Notification\Data\ProviderResult;
use Throwable;

/**
 * Generic aggregator adapter driven by the provider's encrypted credentials JSON:
 *
 * {
 *   "method": "POST" | "GET",
 *   "url": "https://api.example.pk/sms/send",
 *   "format": "json" | "form" | "query",
 *   "auth": {"type": "none|basic|bearer|header|query|body", "username": "", "password": "",
 *            "token": "", "header": "X-Api-Key", "param": "api_key", "value": ""},
 *   "fields": {"to": "msisdn", "body": "text", "sender": "mask", "unicode": "unicode"},
 *   "unicode_values": {"true": "1", "false": "0"},
 *   "static": {"type": "text"},
 *   "to_format": "e164" | "digits" | "national",
 *   "success": {"http_status": [200], "json_path": "status", "equals": ["OK"], "contains": "accepted"},
 *   "message_id_path": "data.message_id",
 *   "cost_path": "data.cost",
 *   "error_path": "error.message",
 *   "timeout": 10
 * }
 *
 * Secrets (auth values and static keys that look like secrets) never appear in request_summary.
 */
final class HttpSmsGateway implements SmsGateway
{
    private const SECRET_KEY_PATTERN = '/(pass|secret|token|key|auth|signature|pwd)/i';

    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        private readonly array $config,
        private readonly ?string $senderId = null,
        private readonly string $label = 'http',
        private readonly ?OutboundUrlGuard $urlGuard = null,
    ) {}

    public function send(string $to, string $body, bool $unicode): ProviderResult
    {
        $url = $this->string('url');
        if ($url === '') {
            return ProviderResult::failed((string) __('core::errors.outbound_url_invalid'), $this->summary($to, $body, $unicode, []));
        }

        $guard = $this->urlGuard ?? app(OutboundUrlGuard::class);
        try {
            $vetted = $guard->validate($url);
        } catch (DomainRuleViolation $violation) {
            return ProviderResult::failed($violation->translatedMessage(), $this->summary($to, $body, $unicode, []));
        }

        $method = strtoupper($this->string('method', 'POST'));
        $format = $this->string('format', $method === 'GET' ? 'query' : 'json');
        $params = $this->buildParams($to, $body, $unicode);
        $summary = $this->summary($to, $body, $unicode, $params);

        try {
            $pending = Http::timeout($this->timeout())
                ->acceptJson()
                ->withoutRedirecting()
                ->withOptions([
                    'curl' => [
                        CURLOPT_RESOLVE => [$vetted->curlResolveEntry()],
                    ],
                ]);
            $request = $this->authenticate($pending, $params);
            $response = $this->dispatch($request, $method, $format, $vetted->url, $params);
        } catch (ConnectionException $exception) {
            return ProviderResult::failed('Connection failed: '.$this->safeMessage($exception), $summary);
        } catch (Throwable $exception) {
            return ProviderResult::failed('Request failed: '.$this->safeMessage($exception), $summary);
        }

        return $this->interpret($response, $summary);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildParams(string $to, string $body, bool $unicode): array
    {
        /** @var array<string, mixed> $fields */
        $fields = is_array($this->config['fields'] ?? null) ? $this->config['fields'] : [];
        $params = is_array($this->config['static'] ?? null) ? $this->config['static'] : [];

        $toField = is_string($fields['to'] ?? null) ? $fields['to'] : 'to';
        $bodyField = is_string($fields['body'] ?? null) ? $fields['body'] : 'message';
        $params[$toField] = $this->formatNumber($to);
        $params[$bodyField] = $body;

        $senderField = $fields['sender'] ?? null;
        if (is_string($senderField) && $senderField !== '' && $this->senderId !== null && $this->senderId !== '') {
            $params[$senderField] = $this->senderId;
        }

        $unicodeField = $fields['unicode'] ?? null;
        if (is_string($unicodeField) && $unicodeField !== '') {
            /** @var array<string, mixed> $values */
            $values = is_array($this->config['unicode_values'] ?? null) ? $this->config['unicode_values'] : [];
            $params[$unicodeField] = $unicode ? ($values['true'] ?? '1') : ($values['false'] ?? '0');
        }

        return $params;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function authenticate(PendingRequest $request, array &$params): PendingRequest
    {
        /** @var array<string, mixed> $auth */
        $auth = is_array($this->config['auth'] ?? null) ? $this->config['auth'] : [];
        $type = is_string($auth['type'] ?? null) ? $auth['type'] : 'none';

        return match ($type) {
            'basic' => $request->withBasicAuth((string) ($auth['username'] ?? ''), (string) ($auth['password'] ?? '')),
            'bearer' => $request->withToken((string) ($auth['token'] ?? '')),
            'header' => $request->withHeaders([(string) ($auth['header'] ?? 'X-Api-Key') => (string) ($auth['value'] ?? $auth['token'] ?? '')]),
            'query', 'body' => (function () use ($request, $auth, &$params): PendingRequest {
                $params[(string) ($auth['param'] ?? 'api_key')] = (string) ($auth['value'] ?? $auth['token'] ?? '');
                if (isset($auth['username_param'], $auth['username'])) {
                    $params[(string) $auth['username_param']] = (string) $auth['username'];
                }
                if (isset($auth['password_param'], $auth['password'])) {
                    $params[(string) $auth['password_param']] = (string) $auth['password'];
                }

                return $request;
            })(),
            default => $request,
        };
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function dispatch(PendingRequest $request, string $method, string $format, string $url, array $params): Response
    {
        if ($method === 'GET' || $format === 'query') {
            return $method === 'GET'
                ? $request->get($url, $params)
                : $request->withQueryParameters($params)->send($method, $url);
        }

        if ($format === 'form') {
            return $request->asForm()->send($method, $url, ['form_params' => $params]);
        }

        return $request->asJson()->send($method, $url, ['json' => $params]);
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    private function interpret(Response $response, array $summary): ProviderResult
    {
        $status = $response->status();
        $rawBody = $response->body();
        $json = $response->json();
        $json = is_array($json) ? $json : null;
        $responseCode = (string) $status;
        $responseBody = Str::limit($this->redact($rawBody), 500, '');

        if ($status >= 300 && $status < 400) {
            return ProviderResult::failed(
                error: (string) __('notification::errors.provider_redirect_blocked'),
                requestSummary: $summary,
                responseCode: $responseCode,
                responseBody: $responseBody,
            );
        }

        if ($this->isSuccess($status, $rawBody, $json)) {
            $messageId = $this->path($json, 'message_id_path');
            $cost = $this->path($json, 'cost_path');

            return ProviderResult::succeeded(
                providerMessageId: $messageId !== null ? Str::limit($messageId, 100, '') : null,
                requestSummary: $summary,
                responseCode: $responseCode,
                responseBody: $responseBody,
                costUnits: is_numeric($cost) ? (float) $cost : null,
            );
        }

        $error = $this->path($json, 'error_path') ?? "Provider rejected the message (HTTP {$status}).";

        return ProviderResult::failed(
            error: Str::limit($error, 500, ''),
            requestSummary: $summary,
            responseCode: $responseCode,
            responseBody: $responseBody,
        );
    }

    /**
     * @param  array<mixed>|null  $json
     */
    private function isSuccess(int $status, string $rawBody, ?array $json): bool
    {
        /** @var array<string, mixed> $success */
        $success = is_array($this->config['success'] ?? null) ? $this->config['success'] : [];

        $statuses = is_array($success['http_status'] ?? null)
            ? array_map('intval', $success['http_status'])
            : null;
        if ($statuses !== null ? ! in_array($status, $statuses, true) : ($status < 200 || $status >= 300)) {
            return false;
        }

        $jsonPath = $success['json_path'] ?? null;
        if (is_string($jsonPath) && $jsonPath !== '') {
            $value = $json !== null ? Arr::get($json, $jsonPath) : null;
            $expected = is_array($success['equals'] ?? null) ? $success['equals'] : [true, 'true', 'ok', 'OK', 'success', 1, '1'];
            $matched = false;
            foreach ($expected as $candidate) {
                if (is_scalar($value) && is_scalar($candidate) && strcasecmp((string) $value, (string) $candidate) === 0) {
                    $matched = true;
                    break;
                }
            }

            if (! $matched) {
                return false;
            }
        }

        $contains = $success['contains'] ?? null;
        if (is_string($contains) && $contains !== '' && ! str_contains(mb_strtolower($rawBody), mb_strtolower($contains))) {
            return false;
        }

        return true;
    }

    /**
     * @param  array<mixed>|null  $json
     */
    private function path(?array $json, string $configKey): ?string
    {
        $path = $this->config[$configKey] ?? null;
        if ($json === null || ! is_string($path) || $path === '') {
            return null;
        }

        $value = Arr::get($json, $path);

        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }

    private function formatNumber(string $to): string
    {
        $digits = preg_replace('/\D+/', '', $to) ?? '';

        return match ($this->string('to_format', 'e164')) {
            'digits' => $digits,
            'national' => str_starts_with($digits, '92') ? '0'.substr($digits, 2) : $digits,
            default => '+'.$digits,
        };
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function summary(string $to, string $body, bool $unicode, array $params): array
    {
        /** @var array<string, mixed> $fields */
        $fields = is_array($this->config['fields'] ?? null) ? $this->config['fields'] : [];
        $bodyField = is_string($fields['body'] ?? null) ? $fields['body'] : 'message';
        $secretValues = $this->secretValues();

        $safeParams = [];
        foreach ($params as $name => $value) {
            if ($name === $bodyField) {
                $safeParams[$name] = '[body '.mb_strlen($body).' chars]';
            } elseif (preg_match(self::SECRET_KEY_PATTERN, (string) $name) === 1
                || (is_scalar($value) && in_array((string) $value, $secretValues, true))) {
                $safeParams[$name] = '[redacted]';
            } else {
                $safeParams[$name] = is_scalar($value) ? (string) $value : '[complex]';
            }
        }

        $url = $this->string('url');
        $parts = parse_url($url);
        $safeUrl = is_array($parts) && isset($parts['host'])
            ? ($parts['scheme'] ?? 'https').'://'.$parts['host'].($parts['path'] ?? '')
            : '';

        return [
            'driver' => 'http',
            'provider' => $this->label,
            'method' => strtoupper($this->string('method', 'POST')),
            'url' => $safeUrl,
            'format' => $this->string('format', 'json'),
            'auth' => is_array($this->config['auth'] ?? null) ? (string) ($this->config['auth']['type'] ?? 'none') : 'none',
            'to' => $this->maskNumber($to),
            'unicode' => $unicode,
            'body_length' => mb_strlen($body),
            'params' => $safeParams,
        ];
    }

    /**
     * @return list<string>
     */
    private function secretValues(): array
    {
        /** @var array<string, mixed> $auth */
        $auth = is_array($this->config['auth'] ?? null) ? $this->config['auth'] : [];
        $values = [];
        foreach (['password', 'token', 'value'] as $key) {
            if (is_string($auth[$key] ?? null) && $auth[$key] !== '') {
                $values[] = $auth[$key];
            }
        }

        return $values;
    }

    private function redact(string $text): string
    {
        foreach ($this->secretValues() as $secret) {
            $text = str_replace($secret, '[redacted]', $text);
        }

        return $text;
    }

    private function safeMessage(Throwable $exception): string
    {
        return Str::limit($this->redact($exception->getMessage()), 300, '');
    }

    private function maskNumber(string $to): string
    {
        $digits = preg_replace('/\D+/', '', $to) ?? '';

        return strlen($digits) > 4 ? str_repeat('*', strlen($digits) - 4).substr($digits, -4) : $digits;
    }

    private function timeout(): int
    {
        $timeout = $this->config['timeout'] ?? 10;

        return is_numeric($timeout) ? max(1, min(30, (int) $timeout)) : 10;
    }

    private function string(string $key, string $default = ''): string
    {
        $value = $this->config[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : $default;
    }
}
