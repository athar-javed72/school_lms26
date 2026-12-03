@php $routePrefix = $portal.'.identity'; @endphp
@component('layouts.app', ['title' => __('identity::screens.profile.title')])
    <x-ui.page-header :title="__('identity::screens.profile.title')" />

    <form method="post" action="{{ route($routePrefix.'.profile.update') }}" class="max-w-lg space-y-4">
        @csrf
        @method('PUT')

        <x-ui.field :label="__('identity::screens.profile.name')" for="name" required>
            <x-ui.input name="name" id="name" :value="old('name', $user->name)" required />
        </x-ui.field>

        <x-ui.field :label="__('identity::screens.profile.name_ur')" for="name_ur">
            <x-ui.input name="name_ur" id="name_ur" :value="old('name_ur', $user->name_ur)" />
        </x-ui.field>

        <x-ui.field :label="__('identity::screens.profile.locale')" for="locale">
            <select name="locale" id="locale" class="w-full h-11 rounded-md border border-border-strong bg-surface px-3 text-sm">
                <option value="en" @selected(old('locale', $user->locale) === 'en')>English</option>
                <option value="ur" @selected(old('locale', $user->locale) === 'ur')>اردو</option>
            </select>
        </x-ui.field>

        <x-ui.field :label="__('identity::screens.profile.urdu_font')" for="urdu_font">
            <select name="urdu_font" id="urdu_font" class="w-full h-11 rounded-md border border-border-strong bg-surface px-3 text-sm">
                <option value="nastaliq" @selected(old('urdu_font', $urduFont) === 'nastaliq')>Nastaliq</option>
                <option value="naskh" @selected(old('urdu_font', $urduFont) === 'naskh')>Naskh</option>
            </select>
        </x-ui.field>

        <x-ui.button type="submit" variant="primary">{{ __('ui.save') }}</x-ui.button>
    </form>
@endcomponent