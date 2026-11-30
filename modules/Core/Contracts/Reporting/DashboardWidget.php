<?php

declare(strict_types=1);

namespace Modules\Core\Contracts\Reporting;

interface DashboardWidget
{
    public function key(): string;

    public function moduleKey(): string;

    public function portal(): string;

    public function permission(): ?string;

    public function titleKey(): string;

    public function sortOrder(): int;
}
