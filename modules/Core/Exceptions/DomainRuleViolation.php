<?php

declare(strict_types=1);

namespace Modules\Core\Exceptions;

use RuntimeException;
use Throwable;

class DomainRuleViolation extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        protected readonly string $errorCode,
        protected readonly string $translationKey,
        protected readonly array $context = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct(__($this->translationKey, $this->context), 0, $previous);
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    public function translationKey(): string
    {
        return $this->translationKey;
    }

    /**
     * @return array<string, mixed>
     */
    public function context(): array
    {
        return $this->context;
    }

    public function translatedMessage(): string
    {
        return __($this->translationKey, $this->context);
    }
}
