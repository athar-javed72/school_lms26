<?php

declare(strict_types=1);

namespace Modules\Core\Data\ImportExport;

final readonly class ImportContext
{
    /**
     * @param  array<string, mixed>  $options
     */
    public function __construct(
        public int $organizationId,
        public ?int $branchId,
        public int $userId,
        public int $importJobId,
        public string $importJobUuid,
        public string $dateFormat = 'Y-m-d',
        public string $duplicateMode = 'skip',
        public bool $updateExisting = false,
        public string $locale = 'en',
        public array $options = [],
    ) {}
}
