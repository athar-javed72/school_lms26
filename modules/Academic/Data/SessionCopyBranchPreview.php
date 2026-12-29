<?php

declare(strict_types=1);

namespace Modules\Academic\Data;

final readonly class SessionCopyBranchPreview
{
    /**
     * @param  list<array{name: string, reason: string}>  $refused
     * @param  list<string>  $warnings
     */
    public function __construct(
        public int $branchId,
        public string $branchName,
        public int $classesToCreate = 0,
        public int $sectionsToCreate = 0,
        public int $subjectsToCreate = 0,
        public int $classesSkipped = 0,
        public int $extraItemsToCreate = 0,
        public array $refused = [],
        public array $warnings = [],
    ) {}
}
