<?php

declare(strict_types=1);

namespace Modules\Settings\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

final class SettingChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $organizationId,
        public readonly string $key,
        public readonly string $scopeType,
        public readonly int $scopeId,
        public readonly mixed $oldValue,
        public readonly mixed $newValue,
    ) {}
}
