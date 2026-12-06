<?php

declare(strict_types=1);

namespace Modules\Approval\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Approval\Actions\BulkApprove;
use Modules\Approval\Models\ApprovalRequest;
use Modules\Identity\Models\User;

final class BulkApproveController extends Controller
{
    public function store(Request $request, BulkApprove $action): RedirectResponse
    {
        $this->authorize('approve', ApprovalRequest::class);

        $data = $request->validate([
            'request_ids' => ['required', 'array', 'min:1'],
            'request_ids.*' => ['required', 'string'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $result = $action->execute(
            $actor,
            $data['request_ids'],
            $data['comment'] ?? null,
        );

        $message = __('approval::screens.bulk.done', [
            'approved' => count($result['approved']),
            'failed' => count($result['failed']),
        ]);

        return redirect()
            ->route('app.approval.inbox.index')
            ->with('toast', $message);
    }
}
