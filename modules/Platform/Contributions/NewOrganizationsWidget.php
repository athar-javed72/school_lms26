<?php

declare(strict_types=1);

namespace Modules\Platform\Contributions;

use Carbon\CarbonImmutable;
use Modules\Core\Contracts\Dashboard\DashboardWidget;
use Modules\Organization\Models\Organization;

final class NewOrganizationsWidget implements DashboardWidget
{
    public function key(): string
    {
        return 'platform.new_organizations';
    }

    public function titleKey(): string
    {
        return 'reporting::widgets.new_organizations';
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
        return 4;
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
        $count = Organization::query()
            ->where('created_at', '>=', CarbonImmutable::now()->subDays(30))
            ->count();

        return [
            'key' => $this->key(),
            'title' => __($this->titleKey()),
            'visible' => true,
            'as_of' => null,
            'empty' => false,
            'body' => [
                'count' => $count,
                'lines' => [
                    ['label' => '', 'value' => (string) $count],
                ],
            ],
        ];
    }
}
