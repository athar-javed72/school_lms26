<?php

declare(strict_types=1);

namespace Modules\Platform\Contributions;

use Modules\Core\Contracts\Dashboard\DashboardWidget;
use Modules\Platform\Enums\SupportAccessStatus;
use Modules\Platform\Models\SupportAccessGrant;

final class SupportSessionsWidget implements DashboardWidget
{
    public function key(): string
    {
        return 'platform.support_sessions';
    }

    public function titleKey(): string
    {
        return 'reporting::widgets.support_sessions';
    }

    public function moduleKey(): string
    {
        return 'platform';
    }

    public function permission(): string
    {
        return 'platform.support_access.view';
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
        $count = SupportAccessGrant::query()->where('status', SupportAccessStatus::Granted->value)->count();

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
