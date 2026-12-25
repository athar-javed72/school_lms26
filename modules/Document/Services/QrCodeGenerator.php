<?php

declare(strict_types=1);

namespace Modules\Document\Services;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

final class QrCodeGenerator
{
    /**
     * Generate a self-contained SVG data URI for inline embedding in PDFs (no remote fetches).
     */
    public function svgDataUri(string $payload, int $size = 120): string
    {
        $svg = $this->svg($payload, $size);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    public function svg(string $payload, int $size = 120): string
    {
        $renderer = new ImageRenderer(
            new RendererStyle(max(48, $size), 1),
            new SvgImageBackEnd,
        );

        $writer = new Writer($renderer);

        return $writer->writeString($payload, 'UTF-8', ErrorCorrectionLevel::M());
    }
}
