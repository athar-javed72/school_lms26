<?php

declare(strict_types=1);

namespace Tests\Support;

use Modules\Approval\Contracts\ApprovalHandler;
use Modules\Approval\Models\ApprovalRequest;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Models\User;

/**
 * Fake approval type used only in tests to exercise engine paths.
 */
final class TestApprovalHandler implements ApprovalHandler
{
    public static bool $applyShouldFail = false;

    public static bool $isMoneyType = false;

    public static int $applyCalls = 0;

    /** @var list<string> */
    public static array $harmless = [];

    /** @var list<array{type: string, id: int, version: string}>|null */
    public static ?array $snapshots = null;

    public static function reset(): void
    {
        self::$applyShouldFail = false;
        self::$isMoneyType = false;
        self::$applyCalls = 0;
        self::$harmless = [];
        self::$snapshots = null;
    }

    public function type(): string
    {
        return 'test_approval';
    }

    public function rules(): array
    {
        return [
            'amount' => ['nullable', 'numeric'],
            'days' => ['nullable', 'integer'],
            'protected_field' => ['nullable', 'boolean'],
            'student_age' => ['nullable', 'integer'],
            'module' => ['nullable', 'string'],
            'note' => ['required', 'string', 'min:3'],
            'version_token' => ['nullable', 'string'],
        ];
    }

    public function validateSubmission(User $requester, array $payload, ?int $branchId): void
    {
        if (self::$applyShouldFail) {
            throw new DomainRuleViolation(
                errorCode: 'approval.test_apply_fail',
                translationKey: 'approval::errors.payload_invalid',
                context: ['errors' => 'simulated failure'],
            );
        }
    }

    public function snapshotTargets(array $payload, ?int $branchId): array
    {
        return self::$snapshots ?? [];
    }

    public function summary(ApprovalRequest $request): array
    {
        return [
            'note' => (string) ($request->payload['note'] ?? ''),
            'amount' => $request->payload['amount'] ?? null,
        ];
    }

    public function apply(ApprovalRequest $request): void
    {
        self::$applyCalls++;
    }

    public function onRejected(ApprovalRequest $request): void {}

    public function onReturned(ApprovalRequest $request): void {}

    public function onWithdrawn(ApprovalRequest $request): void {}

    public function bulkApprovable(): bool
    {
        return true;
    }

    public function allowsExpiry(): bool
    {
        return false;
    }

    public function harmlessChanges(): array
    {
        return self::$harmless;
    }

    public function isMoneyType(): bool
    {
        return self::$isMoneyType;
    }
}
