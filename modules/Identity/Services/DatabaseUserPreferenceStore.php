<?php

declare(strict_types=1);

namespace Modules\Identity\Services;

use Modules\Identity\Contracts\UserPreferenceStore;
use Modules\Identity\Models\User;

final class DatabaseUserPreferenceStore implements UserPreferenceStore
{
    public function get(User $user, string $key, mixed $default = null): mixed
    {
        $preferences = $user->preferenceBag();
        if (! array_key_exists($key, $preferences)) {
            return $default;
        }

        return $preferences[$key];
    }

    public function put(User $user, string $key, mixed $value): void
    {
        $preferences = $user->preferenceBag();
        $preferences[$key] = $value;
        $user->preferences = $preferences;
        $user->save();
    }
}
