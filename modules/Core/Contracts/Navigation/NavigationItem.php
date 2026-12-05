<?php

declare(strict_types=1);

namespace Modules\Core\Contracts\Navigation;

final readonly class NavigationItem
{
    public function __construct(
        public string $portal,
        public string $group,
        public string $labelKey,
        public string $route,
        public ?string $permission = null,
        public string $moduleKey = 'core',
        public int $sortOrder = 100,
        public ?string $icon = null,
        public ?string $badgeKey = null,
        public bool $baseline = false,
    ) {}
}
