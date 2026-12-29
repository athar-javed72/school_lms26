<?php

declare(strict_types=1);

namespace Modules\Academic\Data;

final readonly class SessionCopyStepPreview
{
    /**
     * @param  list<SessionCopyBranchPreview>  $branches
     */
    public function __construct(
        public string $stepKey,
        public string $labelKey,
        public array $branches,
        public bool $enabled = true,
    ) {}
}
