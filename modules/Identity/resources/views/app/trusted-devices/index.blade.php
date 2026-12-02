@component('layouts.app', ['title' => __('identity::screens.trusted_devices.title')])
    <x-ui.page-header :title="__('identity::screens.trusted_devices.title')" />

    @if ($devices->isEmpty())
        <x-ui.empty-state
            :title="__('identity::screens.trusted_devices.empty_title')"
            :body="__('identity::screens.trusted_devices.empty_body')"
        />
    @else
        <x-ui.table>
            <x-slot:head>
                <tr>
                    <th class="px-4 py-3 text-start">{{ __('identity::screens.trusted_devices.user') }}</th>
                    <th class="px-4 py-3 text-start">{{ __('identity::screens.trusted_devices.device') }}</th>
                    <th class="px-4 py-3 text-start">{{ __('identity::screens.trusted_devices.last_used') }}</th>
                    <th class="px-4 py-3 text-end">{{ __('ui.actions') }}</th>
                </tr>
            </x-slot:head>
            @foreach ($devices as $device)
                <tr>
                    <td>{{ $device->user?->name ?? '—' }}</td>
                    <td>{{ $device->device_name }}</td>
                    <td>{{ $device->last_used_at?->format('d M Y H:i') ?? '—' }}</td>
                    <td class="text-end">
                        <form method="post" action="{{ route('app.identity.trusted_devices.admin.destroy', $device) }}" class="inline-flex gap-2">
                            @csrf
                            @method('DELETE')
                            <input type="hidden" name="reason" value="Administrator removed trusted device from organization list (IT audit).">
                            <x-ui.button type="submit" size="sm" variant="ghost">{{ __('identity::screens.sessions.remove_device') }}</x-ui.button>
                        </form>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        {{ $devices->links() }}
    @endif
@endcomponent