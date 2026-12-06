<?php

declare(strict_types=1);

namespace Modules\Core\Contracts\Attention;

final readonly class AttentionItem
{
    public function __construct(
        public string $key,
        public string $labelKey,
        public int $count,
        public string $severity,
        public string $href,
        public string $permission,
    ) {}
}
