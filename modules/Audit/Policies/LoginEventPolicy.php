<?php

declare(strict_types=1);

namespace Modules\Audit\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Audit\Models\LoginEvent;
use Modules\Core\Support\Authorization\BasePolicy;

final class LoginEventPolicy extends BasePolicy
{
    public function viewAny(Authenticatable $actor): bool
    {
        return $this->allows($actor, 'audit.login_history.view');
    }

    public function view(Authenticatable $actor, LoginEvent $record): bool
    {
        return $this->allows($actor, 'audit.login_history.view', $record);
    }
}
