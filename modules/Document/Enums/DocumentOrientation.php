<?php

declare(strict_types=1);

namespace Modules\Document\Enums;

enum DocumentOrientation: string
{
    case Portrait = 'portrait';
    case Landscape = 'landscape';

    public function label(): string
    {
        return __("document::enums.orientation.{$this->value}");
    }
}
