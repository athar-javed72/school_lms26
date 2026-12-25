<?php

declare(strict_types=1);

namespace Modules\Document\Data;

use Modules\Document\Enums\PdfPaperPreset;

final readonly class PdfOptions
{
    public PdfPaperPreset $paperPreset;

    public float $marginTopMm;

    public float $marginBottomMm;

    public float $marginLeftMm;

    public float $marginRightMm;

    public function __construct(
        PdfPaperPreset|string $paperPreset = PdfPaperPreset::A4,
        ?float $marginTopMm = null,
        ?float $marginBottomMm = null,
        ?float $marginLeftMm = null,
        ?float $marginRightMm = null,
        public bool $printBackground = true,
        public ?string $headerHtml = null,
        public ?string $footerHtml = null,
        public ?bool $landscape = null,
    ) {
        $resolvedPreset = $paperPreset instanceof PdfPaperPreset
            ? $paperPreset
            : PdfPaperPreset::from($paperPreset);

        $defaultMargin = $resolvedPreset->defaultMarginMm();

        $this->paperPreset = $resolvedPreset;
        $this->marginTopMm = $marginTopMm ?? $defaultMargin;
        $this->marginBottomMm = $marginBottomMm ?? $defaultMargin;
        $this->marginLeftMm = $marginLeftMm ?? $defaultMargin;
        $this->marginRightMm = $marginRightMm ?? $defaultMargin;
    }

    public static function a4(): self
    {
        return new self(paperPreset: PdfPaperPreset::A4);
    }

    public static function a4Landscape(): self
    {
        return new self(paperPreset: PdfPaperPreset::A4Landscape);
    }

    public static function legal(): self
    {
        return new self(paperPreset: PdfPaperPreset::Legal);
    }

    public static function a5(): self
    {
        return new self(paperPreset: PdfPaperPreset::A5);
    }

    public static function cr80Sheet(): self
    {
        return new self(paperPreset: PdfPaperPreset::Cr80Sheet);
    }
}
