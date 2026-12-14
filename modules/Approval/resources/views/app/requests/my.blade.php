@component('layouts.app', ['title' => __('approval::screens.requests.my_title')])
    <x-ui.page-header :title="__('approval::screens.requests.my_title')" />

    @if ($requests->isEmpty())
        <x-ui.empty-state :title="__('approval::screens.requests.empty')" />
    @else
        <x-ui.table>
            <x-slot:head>
                <tr>
                    <th class="px-3 py-2 text-start">{{ __('approval::screens.requests.number') }}</th>
                    <th class="px-3 py-2 text-start">{{ __('approval::screens.requests.type') }}</th>
                    <th class="px-3 py-2 text-start">{{ __('approval::screens.requests.status') }}</th>
                    <th class="px-3 py-2 text-start">{{ __('approval::screens.requests.submitted') }}</th>
                </tr>
            </x-slot:head>
            @foreach ($requests as $item)
                <tr>
                    <td>
                        <a class="text-accent-700 underline" href="{{ route('app.approval.requests.show', $item->uuid) }}">
                            <bdi dir="ltr">{{ $item->request_no }}</bdi>
                        </a>
                    </td>
                    <td>{{ $item->request_type }}</td>
                    <td>{{ $item->status->label() }}</td>
                    <td><x-ui.date :value="$item->submitted_at" /></td>
                </tr>
            @endforeach
        </x-ui.table>
        <div class="mt-4">{{ $requests->links() }}</div>
    @endif
@endcomponent
