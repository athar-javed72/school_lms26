<?php

declare(strict_types=1);

namespace Modules\Core\Adapters\VirusScanning;

use Modules\Core\Contracts\VirusScanner;

final class NullScanner implements VirusScanner
{
    public function scan(string $absolutePath): bool
    {
        return true;
    }
}
