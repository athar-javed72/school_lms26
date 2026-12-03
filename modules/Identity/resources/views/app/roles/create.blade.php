@component('layouts.app', ['title' => __('identity::screens.roles.create')])
    <x-ui.page-header :title="__('identity::screens.roles.create')" />

    <form method="post" action="{{ route('app.identity.roles.store') }}" class="max-w-2xl space-y-4">
        @csrf
        <x-ui.field :label="__('identity::screens.roles.fields.name')" for="name" required><x-ui.input name="name" id="name" required /></x-ui.field>
        <x-ui.field :label="__('identity::screens.roles.fields.name_ur')" for="name_ur"><x-ui.input name="name_ur" id="name_ur" dir="rtl" /></x-ui.field>
        <x-ui.field :label="__('identity::screens.roles.fields.description')" for="description"><x-ui.input name="description" id="description" /></x-ui.field>
        <x-ui.field :label="__('identity::screens.roles.fields.template')" for="template_role_uuid">
            <select name="template_role_uuid" id="template_role_uuid" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm">
                <option value="">{{ __('ui.not_set') }}</option>
                @foreach ($templates as $template)
                    <option value="{{ $template->uuid }}">{{ $template->localizedName() }}</option>
                @endforeach
            </select>
        </x-ui.field>
        <x-ui.field :label="__('identity::screens.roles.fields.portal')" for="portal">
            <select name="portal" id="portal" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm" required>
                @foreach ($portals as $portal)
                    <option value="{{ $portal->value }}">{{ $portal->value }}</option>
                @endforeach
            </select>
        </x-ui.field>
        <x-ui.field :label="__('identity::screens.roles.fields.default_visibility')" for="default_visibility">
            <select name="default_visibility" id="default_visibility" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm" required>
                @foreach ($visibilities as $visibility)
                    <option value="{{ $visibility->value }}">{{ $visibility->label() }}</option>
                @endforeach
            </select>
        </x-ui.field>
        <x-ui.button type="submit" variant="primary">{{ __('ui.confirm') }}</x-ui.button>
    </form>
@endcomponent