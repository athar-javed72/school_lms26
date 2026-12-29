<?php

declare(strict_types=1);

namespace Modules\Academic\Contracts;

use Modules\Academic\Data\SessionCloseCheckResult;
use Modules\Academic\Models\AcademicSession;

interface SessionCloseCheck
{
    public function key(): string;

    public function check(AcademicSession $session): SessionCloseCheckResult;
}
