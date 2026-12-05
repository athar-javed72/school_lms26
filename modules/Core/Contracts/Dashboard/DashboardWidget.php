<?php

declare(strict_types=1);

namespace Modules\Core\Contracts\Dashboard;

interface DashboardWidget
{
    public function key(): string;

    public function titleKey(): string;

    public function moduleKey(): string;

    public function permission(): ?string;

    public function width(): int;

    /**
     * @return list<string>
     */
    public function roles(): array;

    /**
     * @return list<string>
     */
    public function portals(): array;

    public function source(): string;

    public function isVisible(): bool;

    /**
     * @return array<string, mixed>
     */
    public function payload(): array;
}
