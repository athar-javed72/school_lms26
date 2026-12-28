<?php

declare(strict_types=1);

namespace Modules\Academic\Contracts;

use Modules\Academic\Data\SessionCloseCheckResult;
use Modules\Academic\Models\AcademicSession;

interface SessionCloseCheckRegistry
{
    public function register(SessionCloseCheck $check): void;

    /**
     * @return list<SessionCloseCheck>
     */
    public function all(): array;

    /**
     * @return list<SessionCloseCheckResult>
     */
    public function run(AcademicSession $session): array;
}
