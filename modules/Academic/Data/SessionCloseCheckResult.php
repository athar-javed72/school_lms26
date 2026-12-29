<?php

declare(strict_types=1);

namespace Modules\Academic\Data;

final readonly class SessionCloseCheckResult
{
    public function __construct(
        public bool $passed,
        public string $message,
        public ?string $link = null,
        public ?string $key = null,
    ) {}
}
