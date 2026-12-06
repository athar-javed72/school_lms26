<?php

declare(strict_types=1);

namespace Modules\Platform\Contributions;

use Carbon\CarbonImmutable;
use Modules\Core\Contracts\Dashboard\DashboardWidget;
use Modules\Core\Services\Formatting;

final class UsageLimitsWidget implements DashboardWidget
{
    public function key(): string
    {
        return 'platform.usage_limits';
    }

    public function titleKey(): string
    {
        return 'reporting::widgets.usage_limits';
    }

    public function moduleKey(): string
    {
        return 'platform';
    }

    public function permission(): string
    {
        return 'platform.usage.view';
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
        return 'snapshot';
    }

    public function isVisible(): bool
    {
        return true;
    }

    public function payload(): array
    {
        return [
            'key' => $this->key(),
            'title' => __($this->titleKey()),
            'visible' => true,
            'as_of' => Formatting::date(CarbonImmutable::now(), 'datetime'),
            'empty' => true,
            'body' => ['message' => __('reporting::widgets.usage_empty')],
        ];
    }
}
