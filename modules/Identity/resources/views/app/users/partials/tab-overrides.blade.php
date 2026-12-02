<x-ui.button class="mb-4" :href="route('app.identity.permission_overrides.index', ['user_uuid' => $user->uuid])" variant="secondary">
    {{ __('identity::screens.permission_overrides.title') }}
</x-ui.button>

<x-ui.table>
    <x-slot:head>
        <tr>
            <th class="px-4 py-3 text-start">{{ __('identity::screens.permission_overrides.fields.permission') }}</th>
            <th class="px-4 py-3 text-start">{{ __('identity::screens.permission_overrides.fields.effect') }}</th>
        </tr>
    </x-slot:head>
    @forelse ($user->permissionOverrides->where('revoked_at', null) as $override)
        <tr>
            <td>{{ $override->permission?->localizedLabel() }}</td>
            <td>{{ $override->effect->label() }}</td>
        </tr>
    @empty
        <tr><td colspan="2" class="px-4 py-6 text-ink-muted">{{ __('identity::screens.permission_overrides.empty') }}</td></tr>
    @endforelse
</x-ui.table>