<?php

declare(strict_types=1);

namespace Modules\Core\Data;

use Modules\Core\Enums\NumberingResetPolicy;

final readonly class NumberingFormat
{
    public function __construct(
        public string $format,
        public int $padding = 5,
        public bool $isGapless = false,
        public NumberingResetPolicy $resetPolicy = NumberingResetPolicy::Never,
    ) {}
}
