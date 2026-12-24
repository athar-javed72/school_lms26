<?php

declare(strict_types=1);

namespace Modules\Core\Data\ImportExport;

final readonly class ImportColumn
{
    /**
     * @param  list<string>  $allowedValues
     * @param  list<string>  $aliases
     */
    public function __construct(
        public string $key,
        public string $labelEn,
        public string $labelUr,
        public bool $required = false,
        public string $type = 'string',
        public array $allowedValues = [],
        public ?string $sample = null,
        public ?string $helpEn = null,
        public ?string $helpUr = null,
        public ?string $lookupHint = null,
        public array $aliases = [],
    ) {}

    public function label(?string $locale = null): string
    {
        $resolved = $locale ?? app()->getLocale();

        return $resolved === 'ur' ? $this->labelUr : $this->labelEn;
    }

    public function help(?string $locale = null): ?string
    {
        $resolved = $locale ?? app()->getLocale();

        return $resolved === 'ur' ? $this->helpUr : $this->helpEn;
    }
}
