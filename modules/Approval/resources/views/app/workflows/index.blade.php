@component('layouts.app', ['title' => __('approval::screens.workflows.title')])
    <x-ui.page-header :title="__('approval::screens.workflows.title')" />

    @can('create', Modules\Approval\Models\ApprovalWorkflow::class)
        <form method="post" action="{{ route('app.approval.workflows.store') }}" class="mb-6 flex flex-wrap gap-3">
            @csrf
            <select name="request_type" class="h-11 rounded-md border border-border-strong bg-surface px-3 text-sm" required>
                @foreach ($types as $type)
                    <option value="{{ $type->type }}">{{ $type->type }}</option>
                @endforeach
            </select>
            <x-ui.button type="submit" variant="secondary">{{ __('approval::screens.workflows.create_branch') }}</x-ui.button>
        </form>
    @endcan

    @if ($workflows->isEmpty())
        <x-ui.empty-state :title="__('approval::screens.workflows.empty')" />
    @else
        <x-ui.table>
            <x-slot:head>
                <tr>
                    <th class="px-3 py-2 text-start">{{ __('approval::screens.workflows.type') }}</th>
                    <th class="px-3 py-2 text-start">{{ __('approval::screens.workflows.name') }}</th>
                    <th class="px-3 py-2 text-start">{{ __('approval::screens.workflows.version') }}</th>
                    <th class="px-3 py-2 text-start">{{ __('approval::screens.workflows.branch') }}</th>
                </tr>
            </x-slot:head>
            @foreach ($workflows as $workflow)
                <tr>
                    <td>
                        <a class="text-accent-700 underline" href="{{ route('app.approval.workflows.edit', $workflow->uuid) }}">
                            {{ $workflow->request_type }}
                        </a>
                    </td>
                    <td>{{ $workflow->name }}</td>
                    <td><bdi dir="ltr">{{ $workflow->version }}</bdi></td>
                    <td>{{ $workflow->branch_id ? $workflow->branch_id : __('approval::screens.workflows.default') }}</td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif
@endcomponent
