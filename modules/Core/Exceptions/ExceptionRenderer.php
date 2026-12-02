<?php

declare(strict_types=1);

namespace Modules\Core\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Modules\Core\Support\CorrelationId;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Throwable;

final class ExceptionRenderer
{
    /**
     * Sensitive input keys that must never be flashed back to the session on redirect.
     *
     * @var list<string>
     */
    private const SENSITIVE_INPUT_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'otp',
        'code',
        'token',
        'secret',
        'api_key',
        'cnic',
        'b_form',
        'iban',
        'bank_account',
        'account_number',
    ];

    public static function register(Exceptions $exceptions): void
    {
        $exceptions->report(function (MissingTenantContext $e): void {
            Log::critical('MissingTenantContext encountered outside tenancy bypass.', [
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);
        });

        $exceptions->render(function (Throwable $e, Request $request): JsonResponse|RedirectResponse|Response|null {
            return self::render($e, $request);
        });
    }

    public static function render(Throwable $e, Request $request): JsonResponse|RedirectResponse|Response|null
    {
        $correlationId = self::resolveCorrelationId($request);
        $isJson = $request->expectsJson() || $request->is('api/*');

        if ($e instanceof ValidationException) {
            if ($isJson) {
                return self::jsonError(
                    message: __('core::errors.validation_failed'),
                    errors: $e->errors(),
                    code: 'core.validation_failed',
                    correlationId: $correlationId,
                    status: 422,
                );
            }

            return redirect()
                ->back()
                ->withErrors($e->errors())
                ->withInput(Arr::except($request->input(), self::SENSITIVE_INPUT_KEYS));
        }

        if ($e instanceof TenantSuspended) {
            if ($isJson) {
                return self::jsonError(
                    message: $e->translatedMessage(),
                    errors: (object) [],
                    code: $e->errorCode(),
                    correlationId: $correlationId,
                    status: 423,
                );
            }

            return self::webErrorPage(
                status: 423,
                message: $e->translatedMessage(),
                code: $e->errorCode(),
                correlationId: $correlationId,
            );
        }

        if ($e instanceof PeriodLocked) {
            return self::renderRedirectOrJson(
                isJson: $isJson,
                message: $e->translatedMessage(),
                code: $e->errorCode(),
                correlationId: $correlationId,
                jsonStatus: 423,
            );
        }

        if ($e instanceof EditConflict) {
            $status = ($request->is('api/*') || $request->headers->has('If-Match')) ? 412 : 409;

            if ($isJson) {
                return self::jsonError(
                    message: $e->translatedMessage(),
                    errors: (object) [],
                    code: $e->errorCode(),
                    correlationId: $correlationId,
                    status: $status,
                );
            }

            return self::webErrorPage(
                status: 409,
                message: $e->translatedMessage(),
                code: $e->errorCode(),
                correlationId: $correlationId,
            );
        }

        if ($e instanceof IdempotencyKeyMismatch) {
            return self::renderRedirectOrJson(
                isJson: $isJson,
                message: $e->translatedMessage(),
                code: $e->errorCode(),
                correlationId: $correlationId,
                jsonStatus: 422,
            );
        }

        if ($e instanceof DomainRuleViolation) {
            return self::renderRedirectOrJson(
                isJson: $isJson,
                message: $e->translatedMessage(),
                code: $e->errorCode(),
                correlationId: $correlationId,
                jsonStatus: 422,
            );
        }

        if ($e instanceof ModelNotFoundException || $e instanceof NotFoundHttpException || $e instanceof ModuleNotEnabled) {
            $message = __('core::errors.not_found');

            if ($isJson) {
                return self::jsonError(
                    message: $message,
                    errors: (object) [],
                    code: 'core.not_found',
                    correlationId: $correlationId,
                    status: 404,
                );
            }

            return self::webErrorPage(
                status: 404,
                message: $message,
                code: 'core.not_found',
                correlationId: $correlationId,
            );
        }

        if ($e instanceof AuthorizationException
            || $e instanceof AccessDeniedHttpException
            || ($e instanceof HttpExceptionInterface && $e->getStatusCode() === 403)) {
            $message = __('core::errors.forbidden');

            if ($isJson) {
                return self::jsonError(
                    message: $message,
                    errors: (object) [],
                    code: 'core.forbidden',
                    correlationId: $correlationId,
                    status: 403,
                );
            }

            return self::webErrorPage(
                status: 403,
                message: $message,
                code: 'core.forbidden',
                correlationId: $correlationId,
            );
        }

        if ($e instanceof TooManyRequestsHttpException) {
            $message = __('core::errors.rate_limited');
            $headers = $e->getHeaders();

            if ($isJson) {
                return self::jsonError(
                    message: $message,
                    errors: (object) [],
                    code: 'core.rate_limited',
                    correlationId: $correlationId,
                    status: 429,
                    headers: $headers,
                );
            }

            return self::webErrorPage(
                status: 429,
                message: $message,
                code: 'core.rate_limited',
                correlationId: $correlationId,
                headers: $headers,
            );
        }

        if ($e instanceof HttpExceptionInterface && $e->getStatusCode() === 428) {
            $message = __('core::errors.precondition_required');

            if ($isJson) {
                return self::jsonError(
                    message: $message,
                    errors: (object) [],
                    code: 'core.precondition_required',
                    correlationId: $correlationId,
                    status: 428,
                );
            }

            return self::webErrorPage(
                status: 428,
                message: $message,
                code: 'core.precondition_required',
                correlationId: $correlationId,
            );
        }

        if ($e instanceof HttpExceptionInterface && $e->getStatusCode() === 419) {
            $message = __('core::errors.csrf_mismatch');

            if ($isJson) {
                return self::jsonError(
                    message: $message,
                    errors: (object) [],
                    code: 'core.csrf_mismatch',
                    correlationId: $correlationId,
                    status: 419,
                );
            }

            return self::webErrorPage(
                status: 419,
                message: $message,
                code: 'core.csrf_mismatch',
                correlationId: $correlationId,
            );
        }

        if ($e instanceof AuthenticationException) {
            if ($isJson) {
                return self::jsonError(
                    message: __('core::errors.unauthenticated'),
                    errors: (object) [],
                    code: 'core.unauthenticated',
                    correlationId: $correlationId,
                    status: 401,
                );
            }

            return null;
        }

        if ($e instanceof MissingTenantContext) {
            $message = __('core::errors.server_error');

            if ($isJson) {
                return self::jsonError(
                    message: $message,
                    errors: (object) [],
                    code: 'core.server_error',
                    correlationId: $correlationId,
                    status: 500,
                );
            }

            return self::webErrorPage(
                status: 500,
                message: $message,
                code: 'core.server_error',
                correlationId: $correlationId,
            );
        }

        $serverMessage = __('core::errors.server_error');

        if ($isJson) {
            return self::jsonError(
                message: $serverMessage,
                errors: (object) [],
                code: 'core.server_error',
                correlationId: $correlationId,
                status: 500,
            );
        }

        return self::webErrorPage(
            status: 500,
            message: $serverMessage,
            code: 'core.server_error',
            correlationId: $correlationId,
        );
    }

    private static function renderRedirectOrJson(
        bool $isJson,
        string $message,
        string $code,
        string $correlationId,
        int $jsonStatus,
    ): JsonResponse|RedirectResponse {
        if ($isJson) {
            return self::jsonError(
                message: $message,
                errors: (object) [],
                code: $code,
                correlationId: $correlationId,
                status: $jsonStatus,
            );
        }

        return redirect()
            ->back()
            ->with('error', $message)
            ->with('error_code', $code)
            ->with('correlation_id', $correlationId);
    }

    /**
     * @param  array<string, mixed>|object  $errors
     * @param  array<string, mixed>  $headers
     */
    private static function jsonError(
        string $message,
        array|object $errors,
        string $code,
        string $correlationId,
        int $status,
        array $headers = [],
    ): JsonResponse {
        $headers['X-Correlation-Id'] = $correlationId;

        return response()->json([
            'message' => $message,
            'errors' => $errors,
            'code' => $code,
            'correlation_id' => $correlationId,
        ], $status, $headers);
    }

    /**
     * @param  array<string, mixed>  $headers
     */
    private static function webErrorPage(
        int $status,
        string $message,
        string $code,
        string $correlationId,
        array $headers = [],
    ): Response {
        $headers['X-Correlation-Id'] = $correlationId;

        if (view()->exists("errors.{$status}")) {
            return response()->view("errors.{$status}", [
                'message' => $message,
                'code' => $code,
                'correlationId' => $correlationId,
            ], $status, $headers);
        }

        $safeMessage = e($message);
        $safeCorrelationId = e($correlationId);

        $body = $status === 500
            ? "<p>{$safeMessage}</p><p>Correlation ID: {$safeCorrelationId}</p>"
            : "<p>{$safeMessage}</p><p>Correlation ID: {$safeCorrelationId}</p>";

        return response($body, $status, $headers);
    }

    private static function resolveCorrelationId(Request $request): string
    {
        return CorrelationId::resolve($request);
    }
}
