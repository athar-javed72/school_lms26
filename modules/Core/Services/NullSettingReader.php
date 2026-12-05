<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use Modules\Core\Contracts\SettingReader;

final class NullSettingReader implements SettingReader
{
    public function get(string $key, mixed $default = null): mixed
    {
        unset($key);

        return $default;
    }
}
