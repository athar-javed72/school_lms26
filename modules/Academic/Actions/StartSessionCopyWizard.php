<?php

declare(strict_types=1);

namespace Modules\Academic\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Academic\Contracts\SessionCopyStepRegistry;
use Modules\Academic\Contributions\ClassesAndSectionsCopyStep;
use Modules\Academic\Contributions\ClassSubjectsCopyStep;
use Modules\Academic\Enums\SessionStatus;
use Modules\Academic\Jobs\CopySessionStructure;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Services\AcademicCompatibilityValidator;
use Modules\Academic\Services\SessionCopyPreviewBuilder;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Contracts\Authorization\PermissionChecker;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Enums\BulkOperationStatus;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Models\BulkOperation;
use Modules\Core\Services\BulkOperationRunner;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Models\User;

final class StartSessionCopyWizard
{
    public const OPERATION_TYPE = 'academic.copy_session_structure';

    public function __construct(
        private readonly AuditRecorder $audit,
        private readonly BulkOperationRunner $bulkRunner,
        private readonly SessionCopyPreviewBuilder $previewBuilder,
        private readonly SessionCopyStepRegistry $stepRegistry,
        private readonly AcademicCompatibilityValidator $compatibility,
        private readonly PermissionChecker $permissions,
    ) {}

    /**
     * @param  list<int>  $branchIds
     * @param  list<string>  $selectedStepKeys
     */
    public function execute(
        AcademicSession $source,
        AcademicSession $target,
        array $branchIds,
        array $selectedStepKeys,
        int $actorUserId,
        string $reason,
    ): BulkOperation {
        $organizationId = Tenancy::current()->requireOrganization();
        $trimmedReason = trim($reason);

        if (mb_strlen($trimmedReason) < 10) {
            throw new DomainRuleViolation(
                errorCode: 'academic.reason_required',
                translationKey: 'academic::errors.reason_required',
            );
        }

        if ((int) $source->id === (int) $target->id || (int) $source->institution_id !== (int) $target->institution_id) {
            throw new DomainRuleViolation(
                errorCode: 'academic.wizard_incompatible_sessions',
                translationKey: 'academic::errors.wizard_incompatible_sessions',
            );
        }

        if ($target->status !== SessionStatus::Planning) {
            throw new DomainRuleViolation(
                errorCode: 'academic.wizard_target_not_planning',
                translationKey: 'academic::errors.wizard_target_not_planning',
            );
        }

        if (! $this->compatibility->tracksCompatible($target->track, $source->track)) {
            throw new DomainRuleViolation(
                errorCode: 'academic.wizard_incompatible_sessions',
                translationKey: 'academic::errors.wizard_incompatible_sessions',
            );
        }

        $branchIds = array_values(array_unique(array_map('intval', $branchIds)));
        if ($branchIds === []) {
            throw new DomainRuleViolation(
                errorCode: 'academic.wizard_branch_required',
                translationKey: 'academic::errors.wizard_branch_required',
            );
        }

        $user = User::query()->findOrFail($actorUserId);
        foreach ($branchIds as $branchId) {
            if (
                ! $this->permissions->can($user, 'academic.class.create', $branchId)
                || ! $this->permissions->can($user, 'academic.section.create', $branchId)
            ) {
                throw new DomainRuleViolation(
                    errorCode: 'academic.wizard_permission_revoked',
                    translationKey: 'academic::errors.wizard_permission_revoked',
                );
            }
        }

        // Prevent a second concurrent run targeting the same planning session (Owner Decision J).
        $running = BulkOperation::query()
            ->where('operation_type', self::OPERATION_TYPE)
            ->whereIn('status', [BulkOperationStatus::Pending->value, BulkOperationStatus::Running->value])
            ->get()
            ->first(static fn (BulkOperation $op): bool => (int) ($op->parameters['target_session_id'] ?? 0) === (int) $target->id);

        if ($running instanceof BulkOperation) {
            throw new DomainRuleViolation(
                errorCode: 'academic.wizard_already_running',
                translationKey: 'academic::errors.wizard_already_running',
            );
        }

        $steps = array_values(array_unique(array_merge([ClassesAndSectionsCopyStep::KEY], $selectedStepKeys)));
        $copySubjects = in_array(ClassSubjectsCopyStep::KEY, $steps, true);
        $preview = $this->previewBuilder->build($source, $target, $branchIds, $copySubjects);

        $parameters = [
            'source_session_id' => (int) $source->id,
            'source_session_uuid' => $source->uuid,
            'source_session_name' => $source->name,
            'target_session_id' => (int) $target->id,
            'target_session_uuid' => $target->uuid,
            'target_session_name' => $target->name,
            'branch_ids' => $branchIds,
            'steps' => $steps,
            'preview_totals' => $preview['totals'],
        ];

        return DB::transaction(function () use (
            $source,
            $target,
            $branchIds,
            $steps,
            $copySubjects,
            $preview,
            $parameters,
            $actorUserId,
            $organizationId,
            $trimmedReason,
        ): BulkOperation {
            $classItems = $preview['copyable_classes'];
            $initialSummary = [
                'classes_created' => 0,
                'sections_created' => 0,
                'subjects_created' => 0,
                'classes_skipped' => $preview['totals']['classes_skipped'],
                'refused_count' => $preview['totals']['refused_count'],
                'branches' => [],
                'warnings' => [],
                'errors' => [],
            ];

            $operation = $this->bulkRunner->createPending(
                operationType: self::OPERATION_TYPE,
                userId: $actorUserId,
                totalItems: count($classItems),
                parameters: $parameters,
                branchId: count($branchIds) === 1 ? $branchIds[0] : null,
                initialSummary: $initialSummary,
            );

            $jobs = [];
            foreach ($classItems as $item) {
                $jobs[] = new CopySessionStructure(
                    bulkOperationId: (int) $operation->id,
                    sourceClassId: $item['source_class_id'],
                    sourceSessionId: (int) $source->id,
                    targetSessionId: (int) $target->id,
                    branchId: $item['branch_id'],
                    actorUserId: $actorUserId,
                    copySubjectsFromSource: $copySubjects,
                );
            }

            foreach ($this->stepRegistry->prepareStandaloneJobs($operation, $source, $target, $branchIds, $steps, $actorUserId) as $job) {
                $jobs[] = $job;
            }

            $finalOp = $this->bulkRunner->dispatchForOperation($operation, $jobs, 'bulk');

            $this->audit->record(new AuditEntry(
                action: 'academic.session_copy.started',
                module: 'academic',
                auditableType: 'academic_session',
                auditableId: (int) $target->id,
                auditableUuid: $target->uuid,
                oldValues: null,
                newValues: $parameters + ['bulk_operation_uuid' => $finalOp->uuid],
                reason: $trimmedReason,
                metadata: ['organization_id' => $organizationId, 'user_id' => $actorUserId],
            ));

            return $finalOp;
        });
    }
}
