<?php

declare(strict_types=1);

namespace Modules\Platform\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

final class TenantStateChanged
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly int $organizationId,
        public readonly string $from,
        public readonly string $to,
    ) {}
}
