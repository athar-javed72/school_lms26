<?php

declare(strict_types=1);

namespace Modules\Core\Exceptions;

use Throwable;

final class PeriodLocked extends DomainRuleViolation
{
    public function __construct(
        public readonly string $periodLabel,
        ?Throwable $previous = null,
    ) {
        parent::__construct(
            errorCode: 'core.period_locked',
            translationKey: 'core::errors.period_locked',
            context: ['period' => $this->periodLabel],
            previous: $previous,
        );
    }
}
