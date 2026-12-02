@component('layouts.app', ['title' => __('identity::screens.role_assignments.title')])
    <x-ui.page-header :title="__('identity::screens.role_assignments.title')" />
    <x-ui.alert tone="info" class="mb-4">{{ __('identity::screens.role_assignments.subset_rule') }}</x-ui.alert>

    <form method="post" action="{{ route('app.identity.role_assignments.store') }}" class="max-w-2xl space-y-4">
        @csrf
        <x-ui.field :label="__('identity::screens.role_assignments.fields.user')">
            <select name="user_id" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm" required>
                @foreach ($users as $user)
                    <option value="{{ $user->id }}" @selected($preselectedUser?->id === $user->id)>{{ $user->name }}</option>
                @endforeach
            </select>
        </x-ui.field>
        <x-ui.field :label="__('identity::screens.role_assignments.fields.role')">
            <select name="role_id" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm" required>
                @foreach ($roles as $role)
                    <option value="{{ $role->id }}">{{ $role->localizedName() }}</option>
                @endforeach
            </select>
        </x-ui.field>
        <x-ui.field :label="__('identity::screens.role_assignments.fields.scope_type')">
            <select name="scope_type" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm" required>
                @foreach ($scopeTypes as $scopeType)
                    <option value="{{ $scopeType->value }}">{{ $scopeType->label() }}</option>
                @endforeach
            </select>
        </x-ui.field>
        <x-ui.field :label="__('identity::screens.role_assignments.fields.scope_id')">
            <x-ui.input name="scope_id" type="number" min="1" />
        </x-ui.field>
        <x-ui.field :label="__('identity::screens.role_assignments.fields.visibility')">
            <select name="visibility" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm">
                <option value="">{{ __('ui.not_set') }}</option>
                @foreach ($visibilities as $visibility)
                    <option value="{{ $visibility->value }}">{{ $visibility->label() }}</option>
                @endforeach
            </select>
        </x-ui.field>
        <x-ui.field :label="__('identity::screens.role_assignments.fields.starts_on')">
            <x-ui.input name="starts_on" type="date" required />
        </x-ui.field>
        <x-ui.field :label="__('identity::screens.role_assignments.fields.ends_on')">
            <x-ui.input name="ends_on" type="date" />
        </x-ui.field>
        <x-ui.field :label="__('ui.reason')">
            <x-ui.input name="reason" />
        </x-ui.field>
        <x-ui.button type="submit" variant="primary">{{ __('ui.confirm') }}</x-ui.button>
    </form>
@endcomponent