<?php

declare(strict_types=1);

namespace Modules\Platform\Contributions;

use Modules\Core\Contracts\Dashboard\DashboardWidget;
use Modules\Organization\Enums\OrganizationStatus;
use Modules\Organization\Models\Organization;

final class TenantsByStateWidget implements DashboardWidget
{
    public function key(): string
    {
        return 'platform.tenants_by_state';
    }

    public function titleKey(): string
    {
        return 'reporting::widgets.tenants_by_state';
    }

    public function moduleKey(): string
    {
        return 'platform';
    }

    public function permission(): string
    {
        return 'platform.organization.view';
    }

    public function width(): int
    {
        return 6;
    }

    public function roles(): array
    {
        return [];
    }

    public function portals(): array
    {
        return ['platform'];
    }

    public function source(): string
    {
        return 'live';
    }

    public function isVisible(): bool
    {
        return true;
    }

    public function payload(): array
    {
        $lines = [];
        $counts = [];
        foreach (OrganizationStatus::cases() as $status) {
            $count = Organization::query()->where('status', $status->value)->count();
            $counts[$status->value] = $count;
            $lines[] = [
                'label' => $status->label(),
                'value' => (string) $count,
            ];
        }

        return [
            'key' => $this->key(),
            'title' => __($this->titleKey()),
            'visible' => true,
            'as_of' => null,
            'empty' => false,
            'body' => [
                'counts' => $counts,
                'lines' => $lines,
            ],
        ];
    }
}
