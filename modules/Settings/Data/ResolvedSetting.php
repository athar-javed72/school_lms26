<?php

declare(strict_types=1);

namespace Modules\Settings\Data;

final readonly class ResolvedSetting
{
    public function __construct(
        public string $key,
        public mixed $value,
        public string $source,
        public bool $overridden,
    ) {}
}
