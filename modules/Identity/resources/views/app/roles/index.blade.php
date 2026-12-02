@component('layouts.app', ['title' => __('identity::screens.roles.title')])
    <x-ui.page-header :title="__('identity::screens.roles.title')">
        <x-slot:actions>
            @can('create', \Modules\Identity\Models\Role::class)
                <x-ui.button :href="route('app.identity.roles.create')" variant="primary">{{ __('identity::screens.roles.create') }}</x-ui.button>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    @if ($roles->isEmpty())
        <x-ui.empty-state :title="__('identity::screens.roles.empty')" />
    @else
        <x-ui.table>
            <x-slot:head>
                <tr>
                    <th class="px-4 py-3 text-start">{{ __('identity::screens.roles.fields.name') }}</th>
                    <th class="px-4 py-3 text-start">Slug</th>
                    <th class="px-4 py-3 text-start">{{ __('ui.actions') }}</th>
                </tr>
            </x-slot:head>
            @foreach ($roles as $role)
                <tr>
                    <td>
                        <a href="{{ route('app.identity.roles.edit', $role) }}" class="font-medium text-ink hover:underline">
                            {{ $role->localizedName() }}
                        </a>
                        @if ($role->is_customized)
                            <x-ui.badge tone="info" class="ms-2">{{ __('identity::screens.roles.customized') }}</x-ui.badge>
                        @endif
                    </td>
                    <td class="text-ink-muted">{{ $role->slug }}</td>
                    <td>
                        <x-ui.button :href="route('app.identity.roles.edit', $role)" size="sm" variant="ghost">{{ __('identity::screens.roles.edit') }}</x-ui.button>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif
@endcomponent