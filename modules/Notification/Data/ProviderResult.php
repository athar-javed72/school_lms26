<?php

declare(strict_types=1);

namespace Modules\Notification\Data;

/**
 * Outcome of one provider call. requestSummary must never contain credentials.
 */
final readonly class ProviderResult
{
    /**
     * @param  array<string, mixed>  $requestSummary
     */
    public function __construct(
        public bool $success,
        public ?string $providerMessageId = null,
        public ?string $responseCode = null,
        public ?string $responseBody = null,
        public ?string $error = null,
        public ?float $costUnits = null,
        public array $requestSummary = [],
    ) {}

    /**
     * @param  array<string, mixed>  $requestSummary
     */
    public static function succeeded(
        ?string $providerMessageId,
        array $requestSummary = [],
        ?string $responseCode = null,
        ?string $responseBody = null,
        ?float $costUnits = null,
    ): self {
        return new self(
            success: true,
            providerMessageId: $providerMessageId,
            responseCode: $responseCode,
            responseBody: $responseBody,
            costUnits: $costUnits,
            requestSummary: $requestSummary,
        );
    }

    /**
     * @param  array<string, mixed>  $requestSummary
     */
    public static function failed(
        string $error,
        array $requestSummary = [],
        ?string $responseCode = null,
        ?string $responseBody = null,
    ): self {
        return new self(
            success: false,
            responseCode: $responseCode,
            responseBody: $responseBody,
            error: $error,
            requestSummary: $requestSummary,
        );
    }
}
