<?php

declare(strict_types=1);

namespace Modules\Reporting\Support;

use Modules\Core\Contracts\Dashboard\DashboardWidget;
use Modules\Core\Contracts\Dashboard\DashboardWidgetRegistry as DashboardWidgetRegistryContract;

final class DashboardWidgetRegistry implements DashboardWidgetRegistryContract
{
    /**
     * @var array<string, DashboardWidget>
     */
    private array $widgets = [];

    public function register(DashboardWidget $widget): void
    {
        $this->widgets[$widget->key()] = $widget;
    }

    public function find(string $key): ?DashboardWidget
    {
        return $this->widgets[$key] ?? null;
    }

    public function forPortal(string $portal): array
    {
        return array_values(array_filter(
            $this->widgets,
            static fn (DashboardWidget $widget): bool => in_array($portal, $widget->portals(), true),
        ));
    }
}
