<?php

declare(strict_types=1);

namespace Modules\Academic\Contributions;

use Modules\Academic\Contracts\SessionCopyStep;
use Modules\Academic\Data\SessionCopyBranchPreview;
use Modules\Academic\Data\SessionCopyStepPreview;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Services\SessionCopyPreviewBuilder;
use Modules\Core\Models\BulkOperation;

final class ClassSubjectsCopyStep implements SessionCopyStep
{
    public const KEY = 'class_subjects';

    public function __construct(
        private readonly SessionCopyPreviewBuilder $previewBuilder,
    ) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function labelKey(): string
    {
        return 'academic::screens.wizard.steps.class_subjects';
    }

    public function descriptionKey(): string
    {
        return 'academic::screens.wizard.steps.class_subjects_help';
    }

    public function sortOrder(): int
    {
        return 20;
    }

    public function isRequired(): bool
    {
        return false;
    }

    public function isDefaultEnabled(): bool
    {
        return true;
    }

    public function preview(
        AcademicSession $source,
        AcademicSession $target,
        array $branchIds,
        array $selectedStepKeys,
    ): SessionCopyStepPreview {
        $enabled = in_array(self::KEY, $selectedStepKeys, true);
        $built = $this->previewBuilder->build($source, $target, $branchIds, $enabled);

        $branches = array_map(
            static fn (SessionCopyBranchPreview $b): SessionCopyBranchPreview => new SessionCopyBranchPreview(
                branchId: $b->branchId,
                branchName: $b->branchName,
                subjectsToCreate: $b->subjectsToCreate,
            ),
            $built['branches'],
        );

        return new SessionCopyStepPreview(
            stepKey: self::KEY,
            labelKey: $this->labelKey(),
            branches: $branches,
            enabled: $enabled,
        );
    }

    public function prepareStandaloneJobs(
        BulkOperation $operation,
        AcademicSession $source,
        AcademicSession $target,
        array $branchIds,
        array $selectedStepKeys,
        int $actorUserId,
    ): array {
        return [];
    }
}
