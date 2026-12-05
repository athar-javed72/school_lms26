<?php

declare(strict_types=1);

namespace Modules\Organization\Support;

use Modules\Organization\Models\Branch;

final class BranchDeactivationRegistry
{
    /**
     * @var list<BranchDeactivationCheck>
     */
    private array $checks = [];

    public function register(BranchDeactivationCheck $check): void
    {
        $this->checks[] = $check;
    }

    public function blockingReason(Branch $branch): ?string
    {
        foreach ($this->checks as $check) {
            $reason = $check->blockingReason($branch);
            if (is_string($reason) && $reason !== '') {
                return $reason;
            }
        }

        return null;
    }
}
