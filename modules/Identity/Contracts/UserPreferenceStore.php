<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

use Modules\Identity\Models\User;

interface UserPreferenceStore
{
    public function get(User $user, string $key, mixed $default = null): mixed;

    public function put(User $user, string $key, mixed $value): void;
}
