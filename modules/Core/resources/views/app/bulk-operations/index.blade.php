@component('layouts.app', ['title' => __('core::screens.bulk.title')])
    <x-ui.page-header :title="__('core::screens.bulk.title')" />
    @if ($operations->isEmpty())
        <x-ui.empty-state :title="__('core::screens.bulk.empty')" />
    @else
        <x-ui.table>
            <x-slot:head>
                <tr>
                    <th class="px-3 py-2 text-start">{{ __('core::screens.bulk.type') }}</th>
                    <th class="px-3 py-2 text-start">{{ __('core::screens.bulk.status') }}</th>
                    <th class="px-3 py-2 text-start">{{ __('core::screens.bulk.progress') }}</th>
                </tr>
            </x-slot:head>
            @foreach ($operations as $operation)
                <tr>
                    <td><a class="text-primary-text" href="{{ route('app.core.bulk_operations.show', $operation->uuid) }}">{{ $operation->operation_type }}</a></td>
                    <td>{{ $operation->status->label() }}</td>
                    <td><bdi dir="ltr">{{ $operation->processed_items }}/{{ $operation->total_items }}</bdi></td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif
@endcomponent
