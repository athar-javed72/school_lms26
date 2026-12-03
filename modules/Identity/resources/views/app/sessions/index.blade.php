@php $routePrefix = $portal ?? 'app'; $routePrefix .= '.identity'; @endphp
@component('layouts.app', ['title' => __('identity::screens.sessions.title')])
    <x-ui.page-header :title="__('identity::screens.sessions.title')" />

    <h3 class="mb-2 text-sm font-semibold text-ink">{{ __('identity::screens.sessions.active') }}</h3>
    @if ($sessions->isEmpty())
        <x-ui.empty-state :title="__('identity::screens.sessions.empty')" />
    @else
        <x-ui.table class="mb-8">
            <x-slot:head>
                <tr>
                    <th class="px-4 py-3 text-start">{{ __('identity::screens.sessions_admin.ip') }}</th>
                    <th class="px-4 py-3 text-start">{{ __('identity::screens.sessions_admin.last_active') }}</th>
                    <th class="px-4 py-3 text-end">{{ __('ui.actions') }}</th>
                </tr>
            </x-slot:head>
            @foreach ($sessions as $session)
                <tr>
                    <td>{{ $session->ip_address ?? '—' }} @if($session->is_current) <x-ui.status-pill tone="info">{{ __('identity::screens.sessions.current') }}</x-ui.status-pill> @endif</td>
                    <td>{{ $session->last_active_at->format('d M Y H:i') }}</td>
                    <td class="text-end">
                        @unless($session->is_current)
                            <form method="post" action="{{ route($routePrefix.'.sessions.destroy', $session->id) }}">
                                @csrf
                                @method('DELETE')
                                <x-ui.button type="submit" size="sm" variant="ghost">{{ __('identity::screens.sessions.revoke') }}</x-ui.button>
                            </form>
                        @endunless
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif

    <h3 class="mb-2 text-sm font-semibold text-ink">{{ __('identity::screens.sessions.devices') }}</h3>
    @if ($devices->isEmpty())
        <x-ui.empty-state :title="__('identity::screens.sessions.devices_empty')" />
    @else
        <x-ui.table>
            <x-slot:head>
                <tr>
                    <th class="px-4 py-3 text-start">{{ __('identity::screens.trusted_devices.device') }}</th>
                    <th class="px-4 py-3 text-start">{{ __('identity::screens.trusted_devices.last_used') }}</th>
                    <th class="px-4 py-3 text-end">{{ __('ui.actions') }}</th>
                </tr>
            </x-slot:head>
            @foreach ($devices as $device)
                <tr>
                    <td>{{ $device->device_name }}</td>
                    <td>{{ $device->last_used_at?->format('d M Y H:i') ?? '—' }}</td>
                    <td class="text-end">
                        <form method="post" action="{{ route($routePrefix.'.trusted_devices.destroy', $device) }}">
                            @csrf
                            @method('DELETE')
                            <x-ui.button type="submit" size="sm" variant="ghost">{{ __('identity::screens.sessions.remove_device') }}</x-ui.button>
                        </form>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif
@endcomponent