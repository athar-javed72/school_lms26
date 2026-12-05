<?php

declare(strict_types=1);

namespace Modules\Organization\Support;

/**
 * DEC-49 preparation. students.current_branch_id is written only by Student enrollment
 * actions in a later phase. Organization branch screens do not maintain that pointer.
 */
final class CurrentBranchPointer
{
    public function note(): string
    {
        return 'students.current_branch_id is reserved for enrollment actions.';
    }
}
