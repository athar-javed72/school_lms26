<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use Modules\Core\Contracts\ImpersonationHandoff;

final class NullImpersonationHandoff implements ImpersonationHandoff
{
    public function pull(string $token): ?array
    {
        return null;
    }
}
