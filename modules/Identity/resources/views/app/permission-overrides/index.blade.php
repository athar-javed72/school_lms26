@component('layouts.app', ['title' => __('identity::screens.permission_overrides.title')])
    <x-ui.page-header :title="__('identity::screens.permission_overrides.title')" />

    <form method="get" class="mb-6">
        <x-ui.field :label="__('identity::screens.permission_overrides.fields.user')">
            <select name="user_uuid" class="w-full max-w-md rounded-md border border-border bg-surface px-3 py-2 text-sm">
                <option value="">{{ __('ui.not_set') }}</option>
                @foreach ($users as $user)
                    <option value="{{ $user->uuid }}" @selected(($selectedUserUuid ?? '') === $user->uuid)>{{ $user->name }}</option>
                @endforeach
            </select>
        </x-ui.field>
        <x-ui.button type="submit" class="mt-2" variant="secondary">{{ __('ui.search') }}</x-ui.button>
    </form>

    <form method="post" action="{{ route('app.identity.permission_overrides.store') }}" class="mb-8 grid max-w-3xl gap-3 md:grid-cols-2">
        @csrf
        <x-ui.field :label="__('identity::screens.permission_overrides.fields.user')">
            <select name="user_uuid" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm" required>
                @foreach ($users as $user)
                    <option value="{{ $user->uuid }}">{{ $user->name }}</option>
                @endforeach
            </select>
        </x-ui.field>
        <x-ui.field :label="__('identity::screens.permission_overrides.fields.permission')">
            <select name="permission_id" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm" required>
                @foreach ($permissions as $permission)
                    <option value="{{ $permission->id }}">{{ $permission->localizedLabel() }}</option>
                @endforeach
            </select>
        </x-ui.field>
        <x-ui.field :label="__('identity::screens.permission_overrides.fields.effect')">
            <select name="effect" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm" required>
                @foreach ($effects as $effect)
                    <option value="{{ $effect->value }}">{{ $effect->label() }}</option>
                @endforeach
            </select>
        </x-ui.field>
        <x-ui.field :label="__('identity::screens.permission_overrides.fields.scope_type')">
            <select name="scope_type" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm" required>
                @foreach ($scopeTypes as $scopeType)
                    <option value="{{ $scopeType->value }}">{{ $scopeType->label() }}</option>
                @endforeach
            </select>
        </x-ui.field>
        <x-ui.field :label="__('ui.reason')" for="override_reason">
            <x-ui.input name="reason" id="override_reason" required />
        </x-ui.field>
        <div class="md:col-span-2">
            <x-ui.button type="submit" variant="primary">{{ __('ui.confirm') }}</x-ui.button>
        </div>
    </form>

    @if ($overrides->isEmpty())
        <x-ui.empty-state :title="__('identity::screens.permission_overrides.empty')" />
    @else
        <x-ui.table>
            <x-slot:head>
                <tr>
                    <th class="px-4 py-3 text-start">{{ __('identity::screens.permission_overrides.fields.user') }}</th>
                    <th class="px-4 py-3 text-start">{{ __('identity::screens.permission_overrides.fields.permission') }}</th>
                    <th class="px-4 py-3 text-start">{{ __('identity::screens.permission_overrides.fields.effect') }}</th>
                    <th class="px-4 py-3 text-end">{{ __('ui.actions') }}</th>
                </tr>
            </x-slot:head>
            @foreach ($overrides as $override)
                <tr>
                    <td>{{ $override->user?->name }}</td>
                    <td>{{ $override->permission?->localizedLabel() }}</td>
                    <td>{{ $override->effect->label() }}</td>
                    <td class="text-end">
                        <form method="post" action="{{ route('app.identity.permission_overrides.destroy', $override) }}">
                            @csrf
                            @method('DELETE')
                            <input type="hidden" name="reason" value="Revoked from list" />
                            <x-ui.button type="submit" size="sm" variant="ghost">{{ __('identity::screens.permission_overrides.revoked') }}</x-ui.button>
                        </form>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        {{ $overrides->links() }}
    @endif
@endcomponent