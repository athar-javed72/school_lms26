<?php

declare(strict_types=1);

namespace Modules\Core\Contracts;

interface VirusScanner
{
    /**
     * Scan a file at the given absolute path. Returns true when clean, false if infected.
     */
    public function scan(string $absolutePath): bool;
}
