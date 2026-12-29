<?php

declare(strict_types=1);

namespace Modules\Academic\Contracts;

use Modules\Academic\Data\SessionCopyStepPreview;
use Modules\Academic\Models\AcademicSession;
use Modules\Core\Models\BulkOperation;

interface SessionCopyStepRegistry
{
    public function register(SessionCopyStep $step): void;

    /**
     * Ordered list of registered steps.
     *
     * @return list<SessionCopyStep>
     */
    public function all(): array;

    /**
     * @param  list<int>  $branchIds
     * @param  list<string>  $selectedStepKeys
     * @return list<SessionCopyStepPreview>
     */
    public function previewAll(
        AcademicSession $source,
        AcademicSession $target,
        array $branchIds,
        array $selectedStepKeys,
    ): array;

    /**
     * @param  list<int>  $branchIds
     * @param  list<string>  $selectedStepKeys
     * @return list<object>
     */
    public function prepareStandaloneJobs(
        BulkOperation $operation,
        AcademicSession $source,
        AcademicSession $target,
        array $branchIds,
        array $selectedStepKeys,
        int $actorUserId,
    ): array;
}
