<?php

declare(strict_types=1);

namespace Modules\Organization\Support;

use Modules\Organization\Models\Branch;

interface BranchDeactivationCheck
{
    /**
     * Return a translation key when deactivation must be blocked, or null when the check passes.
     */
    public function blockingReason(Branch $branch): ?string;
}
