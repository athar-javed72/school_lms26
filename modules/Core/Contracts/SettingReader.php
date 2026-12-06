<?php

declare(strict_types=1);

namespace Modules\Core\Contracts;

interface SettingReader
{
    public function get(string $key, mixed $default = null): mixed;
}
