<?php

declare(strict_types=1);

namespace Modules\Core\Contracts\Dashboard;

interface DashboardWidgetRegistry
{
    public function register(DashboardWidget $widget): void;

    public function find(string $key): ?DashboardWidget;

    /**
     * @return list<DashboardWidget>
     */
    public function forPortal(string $portal): array;
}
