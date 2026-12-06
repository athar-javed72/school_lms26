@component('layouts.app', ['title' => __('audit::screens.history.title')])
    <x-ui.page-header :title="__('audit::screens.history.title')" />
    @if ($logs->isEmpty())
        <x-ui.empty-state :title="__('audit::screens.history.empty')" />
    @else
        <x-ui.table>
            <x-slot:head>
                <tr>
                    <th class="px-3 py-2 text-start">{{ __('audit::screens.logs.when') }}</th>
                    <th class="px-3 py-2 text-start">{{ __('audit::screens.logs.action') }}</th>
                    <th class="px-3 py-2 text-start">{{ __('audit::screens.logs.after') }}</th>
                </tr>
            </x-slot:head>
            @foreach ($logs as $log)
                <tr>
                    <td><x-ui.date :value="$log->created_at" format="datetime" /></td>
                    <td><bdi dir="ltr">{{ $log->action }}</bdi></td>
                    <td>{{ json_encode($log->new_values, JSON_UNESCAPED_UNICODE) }}</td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif
@endcomponent
