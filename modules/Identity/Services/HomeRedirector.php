<?php

declare(strict_types=1);

namespace Modules\Identity\Services;

use Modules\Identity\Models\User;

final class HomeRedirector
{
    public function url(?User $user = null): string
    {
        $user ??= auth()->user();

        if ($user instanceof User && $user->isPlatformUser()) {
            return route('platform.identity.profile.show');
        }

        return route('app.identity.profile.show');
    }
}
