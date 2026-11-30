<?php

declare(strict_types=1);

namespace Modules\Core\Exceptions;

use RuntimeException;
use Throwable;

final class MissingTenantContext extends RuntimeException
{
    public function __construct(string $message = 'Tenant context is required for this operation.', ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
