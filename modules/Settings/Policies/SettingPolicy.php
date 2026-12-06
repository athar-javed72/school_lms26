<?php

declare(strict_types=1);

namespace Modules\Settings\Policies;

use Modules\Core\Support\Authorization\BasePolicy;
use Modules\Identity\Models\User;

final class SettingPolicy extends BasePolicy
{
    public function viewAny(User $actor): bool
    {
        return $this->allows($actor, 'settings.setting.view');
    }

    public function update(User $actor): bool
    {
        return $this->allows($actor, 'settings.setting.update');
    }

    public function updateBranding(User $actor): bool
    {
        return $this->allows($actor, 'settings.branding.update');
    }

    public function updateLanguage(User $actor): bool
    {
        return $this->allows($actor, 'settings.language.update');
    }

    public function updateTerminology(User $actor): bool
    {
        return $this->allows($actor, 'settings.terminology.update');
    }
}
