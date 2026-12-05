@component('layouts.app', ['title' => __('audit::screens.login.title')])
    <x-ui.page-header :title="__('audit::screens.login.title')" />
    @if ($events->isEmpty())
        <x-ui.empty-state :title="__('audit::screens.login.empty')" />
    @else
        <x-ui.table>
            <x-slot:head>
                <tr>
                    <th class="px-3 py-2 text-start">{{ __('audit::screens.login.when') }}</th>
                    <th class="px-3 py-2 text-start">{{ __('audit::screens.login.event') }}</th>
                    <th class="px-3 py-2 text-start">{{ __('audit::screens.login.identifier') }}</th>
                    <th class="px-3 py-2 text-start">{{ __('audit::screens.login.ip') }}</th>
                </tr>
            </x-slot:head>
            @foreach ($events as $event)
                <tr>
                    <td><x-ui.date :value="$event->created_at" format="datetime" /></td>
                    <td>{{ $event->event->label() }}</td>
                    <td><bdi dir="ltr">{{ $event->identifier_masked }}</bdi></td>
                    <td><bdi dir="ltr">{{ $event->ip_address }}</bdi></td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif
@endcomponent
