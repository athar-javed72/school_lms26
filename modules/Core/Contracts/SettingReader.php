<?php

declare(strict_types=1);

namespace Modules\Core\Contracts;

interface SettingReader
{
    public function get(string $key, mixed $default = null): mixed;

    public function getForInstitution(string $key, int $institutionId, mixed $default = null): mixed;
}
