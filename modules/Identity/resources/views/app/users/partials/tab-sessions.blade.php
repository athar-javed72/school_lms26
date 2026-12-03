@if ($sessions->isEmpty())
    <x-ui.empty-state :title="__('identity::screens.users.sessions_empty')" />
@else
    <x-ui.table>
        <x-slot:head>
            <tr>
                <th class="px-4 py-3 text-start">{{ __('identity::screens.sessions_admin.ip') }}</th>
                <th class="px-4 py-3 text-start">{{ __('identity::screens.sessions_admin.last_active') }}</th>
                <th class="px-4 py-3 text-end">{{ __('ui.actions') }}</th>
            </tr>
        </x-slot:head>
        @foreach ($sessions as $session)
            <tr>
                <td>{{ $session->ip_address ?? '—' }}</td>
                <td>{{ $session->last_active_at->format('d M Y H:i') }}</td>
                <td class="text-end">
                    @can('manageSessions', auth()->user())
                        <form method="post" action="{{ route('app.identity.sessions_admin.destroy', $session->id) }}">
                            @csrf
                            @method('DELETE')
                            <x-ui.button type="submit" size="sm" variant="ghost">
                                {{ __('identity::screens.sessions_admin.sign_out') }}
                            </x-ui.button>
                        </form>
                    @endcan
                </td>
            </tr>
        @endforeach
    </x-ui.table>
@endif