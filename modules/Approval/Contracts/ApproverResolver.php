<?php

declare(strict_types=1);

namespace Modules\Approval\Contracts;

use Modules\Approval\Models\ApprovalRequest;
use Modules\Approval\Models\ApprovalRequestStep;
use Modules\Identity\Models\User;

interface ApproverResolver
{
    public function key(): string;

    /**
     * @return list<User>
     */
    public function resolve(ApprovalRequest $request, ApprovalRequestStep $step): array;
}
