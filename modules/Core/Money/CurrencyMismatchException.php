<?php

declare(strict_types=1);

namespace Modules\Core\Money;

use InvalidArgumentException;

final class CurrencyMismatchException extends InvalidArgumentException
{
    public static function between(Currency $expected, Currency $actual): self
    {
        return new self("Currency mismatch: expected [{$expected->code}], got [{$actual->code}].");
    }
}
