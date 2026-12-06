<?php

declare(strict_types=1);

namespace Modules\Core\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Core\Support\Authorization\BasePolicy;

final class NumberingSequencePolicy extends BasePolicy
{
    public function update(Authenticatable $actor): bool
    {
        return $this->allows($actor, 'core.numbering.manage');
    }

    public function viewAny(Authenticatable $actor): bool
    {
        return $this->allows($actor, 'core.numbering.view');
    }
}
