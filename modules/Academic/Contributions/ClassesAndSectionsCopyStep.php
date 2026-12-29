<?php

declare(strict_types=1);

namespace Modules\Academic\Contributions;

use Modules\Academic\Contracts\SessionCopyStep;
use Modules\Academic\Data\SessionCopyStepPreview;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Services\SessionCopyPreviewBuilder;
use Modules\Core\Models\BulkOperation;

final class ClassesAndSectionsCopyStep implements SessionCopyStep
{
    public const KEY = 'classes_and_sections';

    public function __construct(
        private readonly SessionCopyPreviewBuilder $previewBuilder,
    ) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function labelKey(): string
    {
        return 'academic::screens.wizard.steps.classes_and_sections';
    }

    public function descriptionKey(): string
    {
        return 'academic::screens.wizard.steps.classes_and_sections_help';
    }

    public function sortOrder(): int
    {
        return 10;
    }

    public function isRequired(): bool
    {
        return true;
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
        $copySubjects = in_array(ClassSubjectsCopyStep::KEY, $selectedStepKeys, true);
        $built = $this->previewBuilder->build($source, $target, $branchIds, $copySubjects);

        return new SessionCopyStepPreview(
            stepKey: self::KEY,
            labelKey: $this->labelKey(),
            branches: $built['branches'],
            enabled: true,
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
