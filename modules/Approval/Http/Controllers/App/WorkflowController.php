<?php

declare(strict_types=1);

namespace Modules\Approval\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Approval\Actions\SaveWorkflowVersion;
use Modules\Approval\Http\Requests\SaveWorkflowRequest;
use Modules\Approval\Models\ApprovalWorkflow;
use Modules\Approval\Services\ApprovalTypeRegistry;
use Modules\Approval\Services\ApproverResolverRegistry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Models\User;

final class WorkflowController extends Controller
{
    public function index(ApprovalTypeRegistry $types): View
    {
        $this->authorize('viewAny', ApprovalWorkflow::class);

        $workflows = ApprovalWorkflow::query()
            ->where('is_active', true)
            ->with('steps')
            ->orderBy('request_type')
            ->get();

        return view('approval::app.workflows.index', [
            'workflows' => $workflows,
            'types' => $types->all(),
        ]);
    }

    public function edit(string $workflow, ApproverResolverRegistry $resolvers): View
    {
        /** @var ApprovalWorkflow $record */
        $record = ApprovalWorkflow::query()
            ->where('uuid', $workflow)
            ->with('steps')
            ->firstOrFail();

        $this->authorize('update', $record);

        return view('approval::app.workflows.edit', [
            'workflow' => $record,
            'resolvers' => $resolvers->keys(),
        ]);
    }

    public function update(
        SaveWorkflowRequest $request,
        string $workflow,
        SaveWorkflowVersion $action,
    ): RedirectResponse {
        /** @var ApprovalWorkflow $record */
        $record = ApprovalWorkflow::query()->where('uuid', $workflow)->firstOrFail();
        $this->authorize('update', $record);

        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validated();

        try {
            $saved = $action->execute(
                actor: $actor,
                requestType: $record->request_type,
                steps: $data['steps'],
                branchId: isset($data['branch_id']) && $data['branch_id'] !== ''
                    ? (int) $data['branch_id']
                    : $record->branch_id,
                name: $data['name'] ?? $record->name,
            );
        } catch (DomainRuleViolation $e) {
            return back()->withInput()->with('toast', $e->translatedMessage());
        }

        return redirect()
            ->route('app.approval.workflows.edit', $saved->uuid)
            ->with('toast', __('approval::screens.workflows.saved'));
    }

    public function store(Request $request, SaveWorkflowVersion $action, ApprovalTypeRegistry $types): RedirectResponse
    {
        $this->authorize('create', ApprovalWorkflow::class);

        $data = $request->validate([
            'request_type' => ['required', 'string'],
            'branch_id' => ['nullable', 'integer'],
        ]);

        if (! $types->has($data['request_type'])) {
            return back()->with('toast', __('approval::errors.unknown_type'));
        }

        $definition = $types->get($data['request_type']);
        /** @var User $actor */
        $actor = $request->user();

        $branchId = isset($data['branch_id']) ? (int) $data['branch_id'] : Tenancy::current()->activeBranchId;

        try {
            $saved = $action->execute(
                actor: $actor,
                requestType: $data['request_type'],
                steps: $definition->defaultSteps,
                branchId: $branchId,
            );
        } catch (DomainRuleViolation $e) {
            return back()->with('toast', $e->translatedMessage());
        }

        return redirect()
            ->route('app.approval.workflows.edit', $saved->uuid)
            ->with('toast', __('approval::screens.workflows.saved'));
    }
}
