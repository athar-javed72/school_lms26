<?php

declare(strict_types=1);

namespace Modules\Core\Contracts;

/**
 * Validates and normalizes structured setting values contributed by modules.
 */
interface SettingValueValidator
{
    public function validate(mixed $value): mixed;
}
