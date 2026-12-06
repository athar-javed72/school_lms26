<?php

declare(strict_types=1);

namespace Modules\Approval\Actions;

use Modules\Approval\Enums\ApprovalActionType;
use Modules\Approval\Models\ApprovalRequest;
use Modules\Approval\Services\ApprovalTypeRegistry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Models\User;
use Throwable;

final class BulkApprove
{
    public function __construct(
        private readonly ApprovalTypeRegistry $types,
        private readonly DecideApprovalStep $decide,
    ) {}

    /**
     * @param  list<int|string>  $requestIds
     * @return array{approved: list<string>, failed: list<array{uuid: string, error: string}>}
     */
    public function execute(User $actor, array $requestIds, ?string $comment = null): array
    {
        $approved = [];
        $failed = [];

        foreach ($requestIds as $id) {
            /** @var ApprovalRequest|null $request */
            $request = is_numeric($id)
                ? ApprovalRequest::query()->whereKey((int) $id)->first()
                : ApprovalRequest::query()->where('uuid', (string) $id)->first();

            if ($request === null) {
                $failed[] = ['uuid' => (string) $id, 'error' => __('approval::errors.not_found')];

                continue;
            }

            try {
                $handler = $this->types->handler($request->request_type);
                if (! $handler->bulkApprovable()) {
                    throw new DomainRuleViolation(
                        errorCode: 'approval.not_bulk_approvable',
                        translationKey: 'approval::errors.not_bulk_approvable',
                    );
                }

                $this->decide->execute($request, $actor, ApprovalActionType::Approved, $comment);
                $approved[] = $request->uuid;
            } catch (Throwable $e) {
                $failed[] = [
                    'uuid' => $request->uuid,
                    'error' => $e instanceof DomainRuleViolation ? $e->translatedMessage() : $e->getMessage(),
                ];
            }
        }

        return ['approved' => $approved, 'failed' => $failed];
    }
}
