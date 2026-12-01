<?php

declare(strict_types=1);

namespace Modules\Document\Enums;

enum PdfPaperPreset: string
{
    case A4 = 'a4';
    case A4Landscape = 'a4_landscape';
    case Legal = 'legal';
    case A5 = 'a5';
    case Cr80Sheet = 'cr80_sheet';

    public function label(): string
    {
        return match ($this) {
            self::A4 => 'A4 Portrait',
            self::A4Landscape => 'A4 Landscape',
            self::Legal => 'Legal Portrait',
            self::A5 => 'A5 Portrait',
            self::Cr80Sheet => 'CR80 Card Sheet (A4)',
        };
    }

    public function defaultMarginMm(): float
    {
        return match ($this) {
            self::A4, self::A4Landscape, self::Legal => 12.0,
            self::A5 => 10.0,
            self::Cr80Sheet => 6.0,
        };
    }
}
