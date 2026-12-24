<?php

declare(strict_types=1);

namespace Modules\Core\Data\ImportExport;

final readonly class CreatedRecordRef
{
    public function __construct(
        public string $type,
        public int $id,
        public ?string $uuid = null,
    ) {}
}
