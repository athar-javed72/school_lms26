<?php

declare(strict_types=1);

namespace Modules\Core\Enums;

enum NumberingResetPolicy: string
{
    case Never = 'never';
    case Yearly = 'yearly';
    case FiscalYearly = 'fiscal_yearly';
    case Monthly = 'monthly';

    public function label(): string
    {
        return __("core::enums.numbering_reset_policy.{$this->value}");
    }
}
