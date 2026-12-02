<?php

declare(strict_types=1);

namespace Modules\Core\Data;

final readonly class ProcessedImage
{
    public function __construct(
        public string $contents,
        public string $mimeType,
        public string $extension,
        public int $width,
        public int $height,
    ) {}
}
