<?php

declare(strict_types=1);

namespace Modules\Approval\Contracts;

use Modules\Approval\Models\ApprovalRequest;
use Modules\Identity\Models\User;

interface ApprovalHandler
{
    public function type(): string;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function validateSubmission(User $requester, array $payload, ?int $branchId): void;

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array{type: string, id: int, version: string}>
     */
    public function snapshotTargets(array $payload, ?int $branchId): array;

    /**
     * @return array<string, mixed>
     */
    public function summary(ApprovalRequest $request): array;

    public function apply(ApprovalRequest $request): void;

    public function onRejected(ApprovalRequest $request): void;

    public function onReturned(ApprovalRequest $request): void;

    public function onWithdrawn(ApprovalRequest $request): void;

    public function bulkApprovable(): bool;

    public function allowsExpiry(): bool;

    /**
     * Target types whose version changes are declared harmless for this request type.
     *
     * @return list<string>
     */
    public function harmlessChanges(): array;

    public function isMoneyType(): bool;
}
