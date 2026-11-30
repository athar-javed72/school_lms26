<?php

declare(strict_types=1);

namespace Modules\Core\Contracts\Reporting;

interface ReportDefinition
{
    public function key(): string;

    public function moduleKey(): string;

    public function permission(): string;

    public function titleKey(): string;

    public function descriptionKey(): ?string;
}
