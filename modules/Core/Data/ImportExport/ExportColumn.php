<?php

declare(strict_types=1);

namespace Modules\Core\Data\ImportExport;

final readonly class ExportColumn
{
    public function __construct(
        public string $key,
        public string $labelEn,
        public string $labelUr,
        public ?string $maskType = null,
        public ?string $fullViewPermission = 'core.pii.view_full',
    ) {}

    public function label(?string $locale = null): string
    {
        $resolved = $locale ?? app()->getLocale();

        return $resolved === 'ur' ? $this->labelUr : $this->labelEn;
    }
}
