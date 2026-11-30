<?php

declare(strict_types=1);

namespace Modules\Core\Exceptions;

use RuntimeException;
use Throwable;

final class ModuleNotEnabled extends RuntimeException
{
    public function __construct(public readonly string $moduleKey, ?Throwable $previous = null)
    {
        parent::__construct("Module [{$moduleKey}] is not enabled for the current organization.", 0, $previous);
    }
}
