@component('layouts.platform', ['title' => __('audit::screens.platform.title')])
    <x-ui.page-header :title="__('audit::screens.platform.title')" />
    @if ($logs->isEmpty())
        <x-ui.empty-state :title="__('audit::screens.platform.empty')" />
    @else
        <x-ui.table>
            <x-slot:head>
                <tr>
                    <th class="px-3 py-2 text-start">{{ __('audit::screens.logs.when') }}</th>
                    <th class="px-3 py-2 text-start">{{ __('audit::screens.logs.action') }}</th>
                    <th class="px-3 py-2 text-start">{{ __('audit::screens.logs.module') }}</th>
                </tr>
            </x-slot:head>
            @foreach ($logs as $log)
                <tr>
                    <td><x-ui.date :value="$log->created_at" format="datetime" /></td>
                    <td><bdi dir="ltr">{{ $log->action }}</bdi></td>
                    <td>{{ $log->module }}</td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif
@endcomponent
