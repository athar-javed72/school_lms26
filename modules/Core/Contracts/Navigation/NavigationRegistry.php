<?php

declare(strict_types=1);

namespace Modules\Core\Contracts\Navigation;

interface NavigationRegistry
{
    public function add(NavigationItem $item): void;

    /**
     * @param  list<NavigationItem>  $items
     */
    public function addMany(array $items): void;

    /**
     * @return list<NavigationItem>
     */
    public function all(): array;

    /**
     * @param  (callable(string): bool)|null  $isEntitled
     * @param  (callable(string): bool)|null  $hasPermission
     * @return list<NavigationItem>
     */
    public function forPortal(
        string $portal,
        ?callable $isEntitled = null,
        ?callable $hasPermission = null,
    ): array;
}
