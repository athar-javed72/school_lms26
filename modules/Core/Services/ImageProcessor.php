<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use Intervention\Image\ImageManager;
use InvalidArgumentException;
use Modules\Core\Data\ProcessedImage;

final class ImageProcessor
{
    public function process(
        string $rawBytes,
        string $targetExtension,
        int $maxWidth = 2400,
        int $maxHeight = 2400,
    ): ProcessedImage {
        $ext = strtolower($targetExtension);
        if ($ext === 'jpeg') {
            $ext = 'jpg';
        }

        $manager = ImageManager::gd();
        $image = $manager->read($rawBytes)
            ->orient()
            ->scaleDown(width: $maxWidth, height: $maxHeight);

        $encoded = match ($ext) {
            'jpg' => $image->toJpeg(quality: 85),
            'png' => $image->toPng(),
            'webp' => $image->toWebp(quality: 85),
            default => throw new InvalidArgumentException("Unsupported image extension [{$targetExtension}]."),
        };

        $mimeType = match ($ext) {
            'jpg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
        };

        return new ProcessedImage(
            contents: (string) $encoded,
            mimeType: $mimeType,
            extension: $ext,
            width: $image->width(),
            height: $image->height(),
        );
    }
}
