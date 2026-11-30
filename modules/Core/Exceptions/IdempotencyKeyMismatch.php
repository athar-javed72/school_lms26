<?php

declare(strict_types=1);

namespace Modules\Core\Exceptions;

use Throwable;

final class IdempotencyKeyMismatch extends DomainRuleViolation
{
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct(
            errorCode: 'core.idempotency_key_mismatch',
            translationKey: 'core::errors.idempotency_key_mismatch',
            context: [],
            previous: $previous,
        );
    }
}
