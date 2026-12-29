<?php

declare(strict_types=1);

namespace Modules\Academic\Contracts;

use Modules\Academic\Data\SessionCopyStepPreview;
use Modules\Academic\Models\AcademicSession;
use Modules\Core\Models\BulkOperation;

/**
 * DEC-246: Contributed step in the new session wizard (SCR-ACD-003).
 *
 * Academic contributes per-class steps (classes_and_sections, class_subjects);
 * later modules (e.g. P05.1 teaching assignments, P06.2 fee structures, P09.1 timetables)
 * register their own steps and return queued jobs from prepareStandaloneJobs().
 */
interface SessionCopyStep
{
    public function key(): string;

    public function labelKey(): string;

    public function descriptionKey(): string;

    public function sortOrder(): int;

    public function isRequired(): bool;

    public function isDefaultEnabled(): bool;

    /**
     * @param  list<int>  $branchIds
     * @param  list<string>  $selectedStepKeys
     */
    public function preview(
        AcademicSession $source,
        AcademicSession $target,
        array $branchIds,
        array $selectedStepKeys,
    ): SessionCopyStepPreview;

    /**
     * Return standalone queued jobs for non-per-class contributors.
     *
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
