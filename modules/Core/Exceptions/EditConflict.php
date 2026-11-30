<?php

declare(strict_types=1);

namespace Modules\Core\Exceptions;

use Throwable;

final class EditConflict extends DomainRuleViolation
{
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct(
            errorCode: 'core.edit_conflict',
            translationKey: 'core::errors.edit_conflict',
            context: [],
            previous: $previous,
        );
    }
}
