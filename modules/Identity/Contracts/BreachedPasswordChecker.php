<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

interface BreachedPasswordChecker
{
    /**
     * @return bool|null true when compromised, false when safe, null when the check could not run
     */
    public function isCompromised(string $password): ?bool;
}
