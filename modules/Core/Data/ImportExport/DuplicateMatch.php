<?php

declare(strict_types=1);

namespace Modules\Core\Data\ImportExport;

final readonly class DuplicateMatch
{
    public function __construct(
        public string $scope,
        public string $key,
        public string $value,
        public string $message,
    ) {}
}
