<?php

declare(strict_types=1);

namespace Modules\Core\Support\Registries;

use Modules\Core\Contracts\Navigation\NavigationItem;
use Modules\Core\Contracts\Navigation\NavigationRegistry;

final class NavigationRegistryImpl implements NavigationRegistry
{
    /**
     * @var list<NavigationItem>
     */
    private array $items = [];

    public function add(NavigationItem $item): void
    {
        $this->items[] = $item;
    }

    public function addMany(array $items): void
    {
        foreach ($items as $item) {
            $this->add($item);
        }
    }

    public function all(): array
    {
        return $this->items;
    }

    public function forPortal(
        string $portal,
        ?callable $isEntitled = null,
        ?callable $hasPermission = null,
    ): array {
        $filtered = [];

        foreach ($this->items as $item) {
            if ($item->portal !== $portal) {
                continue;
            }

            if ($item->baseline) {
                $filtered[] = $item;

                continue;
            }

            if ($isEntitled !== null && ! $isEntitled($item->moduleKey)) {
                continue;
            }

            if ($hasPermission !== null && $item->permission !== null && ! $hasPermission($item->permission)) {
                continue;
            }

            $filtered[] = $item;
        }

        usort(
            $filtered,
            static fn (NavigationItem $a, NavigationItem $b): int => [$a->sortOrder, $a->labelKey] <=> [$b->sortOrder, $b->labelKey]
        );

        return $filtered;
    }
}
