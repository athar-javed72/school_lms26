<?php

declare(strict_types=1);

namespace Modules\Academic\Data;

final readonly class TemplateApplyResultData
{
    public function __construct(
        public int $levelsCreated,
        public int $progressionsCreated,
        public int $groupsCreated,
        public int $groupLevelsCreated,
        public int $bucketsCreated,
        public int $subjectsCreated,
        public int $mappingsCreated,
        public bool $terminologyOverridden,
        public ?string $note = null,
    ) {}
}
