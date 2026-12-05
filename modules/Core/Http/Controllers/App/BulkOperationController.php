<?php

declare(strict_types=1);

namespace Modules\Core\Http\Controllers\App;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Core\Models\BulkOperation;

final class BulkOperationController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', BulkOperation::class);
        $userId = (int) $request->user()?->getAuthIdentifier();
        $canViewAll = $request->user()?->can('view', new BulkOperation(['user_id' => 0])) ?? false;

        $query = BulkOperation::query()->orderByDesc('id');
        if (! $canViewAll) {
            $query->where('user_id', $userId);
        }

        return view('core::app.bulk-operations.index', [
            'operations' => $query->paginate(25),
        ]);
    }

    public function show(string $bulkOperation): View
    {
        $operation = $this->find($bulkOperation);
        $this->authorize('view', $operation);

        return view('core::app.bulk-operations.show', [
            'operation' => $operation,
        ]);
    }

    public function progress(string $bulkOperation): JsonResponse
    {
        $operation = $this->find($bulkOperation);
        $this->authorize('view', $operation);

        return response()->json([
            'status' => $operation->status->value,
            'total_items' => $operation->total_items,
            'processed_items' => $operation->processed_items,
            'failed_items' => $operation->failed_items,
            'summary' => $operation->summary,
            'result_file_id' => $operation->result_file_id,
        ]);
    }

    private function find(string $uuid): BulkOperation
    {
        return BulkOperation::query()->where('uuid', $uuid)->firstOrFail();
    }
}
