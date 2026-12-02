<?php

declare(strict_types=1);

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Exceptions\IdempotencyKeyMismatch;
use Modules\Core\Models\IdempotencyKey;
use Modules\Core\Support\TenantCache;
use Modules\Core\Tenancy\Tenancy;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class IdempotencyGuard
{
    public const ATTRIBUTE_REF_TYPE = '_idempotency_ref_type';

    public const ATTRIBUTE_REF_ID = '_idempotency_ref_id';

    private const TTL_HOURS = 24;

    public function __construct(
        private readonly TenantCache $cache,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, ?string $mode = null): Response
    {
        if (! in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return $next($request);
        }

        $rawKey = $request->header('Idempotency-Key') ?? $request->input('_idempotency');
        $key = is_string($rawKey) ? trim($rawKey) : '';

        if ($key === '') {
            if ($mode === 'required') {
                throw new DomainRuleViolation(
                    errorCode: 'core.idempotency_key_required',
                    translationKey: 'core::errors.idempotency_key_required',
                );
            }

            return $next($request);
        }

        $key = mb_substr($key, 0, 100);
        $context = Tenancy::current();
        $organizationId = $context->organizationId;
        $userId = $this->resolveUserId($request, $context->userId);

        if ($organizationId === null || $userId === null) {
            return $next($request);
        }

        $routeName = (string) ($request->route()?->getName() ?? $request->path());
        $routeName = mb_substr($routeName, 0, 150);
        $requestHash = $this->computeRequestHash($request, $routeName);
        $cacheSuffix = "u{$userId}_".hash('sha256', $key);

        $existing = IdempotencyKey::query()
            ->where('user_id', $userId)
            ->where('idempotency_key', $key)
            ->first();

        if ($existing !== null) {
            if (! $existing->expires_at->isPast()) {
                return $this->handleExistingRecord($existing, $requestHash, $cacheSuffix);
            }

            $existing->delete();
        }

        $record = $this->createPendingRecord($userId, $key, $routeName, $requestHash);
        if (! $record->wasRecentlyCreated) {
            return $this->handleExistingRecord($record, $requestHash, $cacheSuffix);
        }

        try {
            $response = $next($request);
        } catch (Throwable $e) {
            $record->delete();
            throw $e;
        }

        if ($response->getStatusCode() >= 500) {
            $record->delete();

            return $response;
        }

        $refType = $request->attributes->get(self::ATTRIBUTE_REF_TYPE);
        $refId = $request->attributes->get(self::ATTRIBUTE_REF_ID);

        $record->response_status = $response->getStatusCode();
        $record->response_ref_type = is_string($refType) ? mb_substr($refType, 0, 40) : null;
        $record->response_ref_id = is_numeric($refId) ? (int) $refId : null;
        $record->updated_by = $userId;
        $record->save();

        $snapshot = $this->snapshotResponse($response);
        if ($snapshot !== null) {
            $this->cache->put("idempotency:{$cacheSuffix}:v1", $snapshot, now()->addHours(self::TTL_HOURS));
        }

        return $response;
    }

    private function resolveUserId(Request $request, ?int $contextUserId): ?int
    {
        $authId = $request->user()?->getAuthIdentifier();
        if (is_numeric($authId)) {
            return (int) $authId;
        }

        return $contextUserId;
    }

    private function createPendingRecord(
        int $userId,
        string $key,
        string $routeName,
        string $requestHash,
    ): IdempotencyKey {
        try {
            /** @var IdempotencyKey $record */
            $record = IdempotencyKey::query()->create([
                'user_id' => $userId,
                'idempotency_key' => $key,
                'route_name' => $routeName,
                'request_hash' => $requestHash,
                'expires_at' => now()->addHours(self::TTL_HOURS),
                'created_by' => $userId,
                'updated_by' => $userId,
            ]);

            return $record;
        } catch (QueryException $e) {
            $existing = IdempotencyKey::query()
                ->where('user_id', $userId)
                ->where('idempotency_key', $key)
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            throw $e;
        }
    }

    private function handleExistingRecord(
        IdempotencyKey $existing,
        string $requestHash,
        string $cacheSuffix,
    ): Response {
        if (! hash_equals($existing->request_hash, $requestHash)) {
            throw new IdempotencyKeyMismatch;
        }

        /** @var array{type?: string, status?: int, body?: string, target_url?: string}|null $cached */
        $cached = $this->cache->get("idempotency:{$cacheSuffix}:v1");

        if (is_array($cached)) {
            $status = (int) ($cached['status'] ?? $existing->response_status ?? 200);

            if (($cached['type'] ?? null) === 'redirect' && isset($cached['target_url'])) {
                return redirect()
                    ->to($cached['target_url'], $status)
                    ->header('X-Idempotency-Replayed', 'true');
            }

            if (($cached['type'] ?? null) === 'json' && isset($cached['body'])) {
                return response($cached['body'], $status, [
                    'Content-Type' => 'application/json',
                    'X-Idempotency-Replayed' => 'true',
                ]);
            }

            if (($cached['type'] ?? null) === 'raw' && isset($cached['body'])) {
                return response($cached['body'], $status, [
                    'X-Idempotency-Replayed' => 'true',
                ]);
            }
        }

        return response()->json([
            'idempotent_replay' => true,
            'reference_type' => $existing->response_ref_type,
            'reference_id' => $existing->response_ref_id,
        ], $existing->response_status ?? 200, [
            'X-Idempotency-Replayed' => 'true',
        ]);
    }

    /**
     * @return array{type: string, status: int, body?: string, target_url?: string}|null
     */
    private function snapshotResponse(Response $response): ?array
    {
        $status = $response->getStatusCode();

        if ($response instanceof RedirectResponse) {
            return [
                'type' => 'redirect',
                'status' => $status,
                'target_url' => $response->getTargetUrl(),
            ];
        }

        if ($response instanceof JsonResponse) {
            $content = $response->getContent();

            return [
                'type' => 'json',
                'status' => $status,
                'body' => is_string($content) ? $content : '{}',
            ];
        }

        $content = $response->getContent();
        if (is_string($content)) {
            return [
                'type' => 'raw',
                'status' => $status,
                'body' => $content,
            ];
        }

        return null;
    }

    private function computeRequestHash(Request $request, string $routeName): string
    {
        $payload = Arr::except($request->all(), ['_token', '_idempotency']);
        $normalized = $this->normalizePayload($payload);

        $encoded = json_encode([
            'method' => $request->method(),
            'route' => $routeName,
            'payload' => $normalized,
            'raw' => $request->isJson() ? $request->getContent() : null,
        ], JSON_THROW_ON_ERROR);

        return hash('sha256', $encoded);
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    private function normalizePayload(array $data): array
    {
        $result = [];

        foreach ($data as $key => $value) {
            if ($value instanceof UploadedFile) {
                $result[$key] = [
                    'name' => $value->getClientOriginalName(),
                    'size' => $value->getSize(),
                ];
            } elseif (is_array($value)) {
                $result[$key] = $this->normalizePayload($value);
            } else {
                $result[$key] = $value;
            }
        }

        ksort($result);

        return $result;
    }
}
