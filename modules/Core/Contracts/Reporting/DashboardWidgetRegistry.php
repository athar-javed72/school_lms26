<?php

declare(strict_types=1);

namespace Modules\Core\Contracts\Reporting;

interface DashboardWidgetRegistry
{
    public function register(DashboardWidget $widget): void;

    public function get(string $key): ?DashboardWidget;

    /**
     * @return list<DashboardWidget>
     */
    public function forPortal(string $portal): array;
}
