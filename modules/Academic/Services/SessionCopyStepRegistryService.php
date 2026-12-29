<?php

declare(strict_types=1);

namespace Modules\Academic\Services;

use Modules\Academic\Contracts\SessionCopyStep;
use Modules\Academic\Contracts\SessionCopyStepRegistry;
use Modules\Academic\Models\AcademicSession;
use Modules\Core\Models\BulkOperation;

final class SessionCopyStepRegistryService implements SessionCopyStepRegistry
{
    /** @var array<string, SessionCopyStep> */
    private array $steps = [];

    public function register(SessionCopyStep $step): void
    {
        $this->steps[$step->key()] = $step;
    }

    public function all(): array
    {
        $steps = array_values($this->steps);
        usort($steps, static fn (SessionCopyStep $a, SessionCopyStep $b): int => $a->sortOrder() <=> $b->sortOrder());

        return $steps;
    }

    public function previewAll(
        AcademicSession $source,
        AcademicSession $target,
        array $branchIds,
        array $selectedStepKeys,
    ): array {
        $previews = [];
        foreach ($this->all() as $step) {
            $previews[] = $step->preview($source, $target, $branchIds, $selectedStepKeys);
        }

        return $previews;
    }

    public function prepareStandaloneJobs(
        BulkOperation $operation,
        AcademicSession $source,
        AcademicSession $target,
        array $branchIds,
        array $selectedStepKeys,
        int $actorUserId,
    ): array {
        $jobs = [];
        foreach ($this->all() as $step) {
            if (! $step->isRequired() && ! in_array($step->key(), $selectedStepKeys, true)) {
                continue;
            }

            foreach ($step->prepareStandaloneJobs($operation, $source, $target, $branchIds, $selectedStepKeys, $actorUserId) as $job) {
                $jobs[] = $job;
            }
        }

        return $jobs;
    }
}
