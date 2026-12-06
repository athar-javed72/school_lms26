@component('layouts.app', ['title' => __('settings::screens.language.title')])
    <x-ui.page-header :title="__('settings::screens.language.title')" />
    <form method="post" action="{{ route('app.settings.language.update') }}" class="grid max-w-xl gap-4">
        @csrf
        @method('PUT')
        <x-ui.field :label="__('settings::definitions.default_locale')" for="default_locale" required>
            <select id="default_locale" name="localization[default_locale]" class="h-11 w-full rounded-md border border-border-strong bg-surface px-3 text-sm">
                <option value="en" @selected(old('localization.default_locale', $locale) === 'en')>{{ __('settings::screens.options.en') }}</option>
                <option value="ur" @selected(old('localization.default_locale', $locale) === 'ur')>{{ __('settings::screens.options.ur') }}</option>
            </select>
        </x-ui.field>
        <x-ui.field :label="__('settings::definitions.number_grouping')" for="number_grouping" required>
            <select id="number_grouping" name="localization[number_grouping]" class="h-11 w-full rounded-md border border-border-strong bg-surface px-3 text-sm">
                <option value="international" @selected(old('localization.number_grouping', $grouping) === 'international')>{{ __('settings::screens.options.international') }}</option>
                <option value="south_asian" @selected(old('localization.number_grouping', $grouping) === 'south_asian')>{{ __('settings::screens.options.south_asian') }}</option>
            </select>
        </x-ui.field>
        <x-ui.field :label="__('settings::definitions.date_format')" for="date_format" required>
            <select id="date_format" name="localization[date_format]" class="h-11 w-full rounded-md border border-border-strong bg-surface px-3 text-sm">
                @foreach (['d M Y', 'd/m/Y', 'Y-m-d'] as $format)
                    <option value="{{ $format }}" @selected(old('localization.date_format', $dateFormat) === $format)><bdi dir="ltr">{{ $format }}</bdi></option>
                @endforeach
            </select>
        </x-ui.field>
        <x-ui.field :label="__('settings::definitions.currency_label')" for="currency_label" required>
            <x-ui.input id="currency_label" name="localization[currency_label]" :value="old('localization.currency_label', $currency)" required />
        </x-ui.field>
        <x-ui.field :label="__('settings::definitions.urdu_font')" for="urdu_font" required>
            <select id="urdu_font" name="localization[urdu_font]" class="h-11 w-full rounded-md border border-border-strong bg-surface px-3 text-sm">
                <option value="nastaliq" @selected(old('localization.urdu_font', $urduFont) === 'nastaliq')>{{ __('settings::screens.options.nastaliq') }}</option>
                <option value="naskh" @selected(old('localization.urdu_font', $urduFont) === 'naskh')>{{ __('settings::screens.options.naskh') }}</option>
            </select>
        </x-ui.field>
        <x-ui.field :label="__('settings::screens.reason')" for="reason">
            <x-ui.input id="reason" name="reason" :value="old('reason')" />
        </x-ui.field>
        <x-ui.button type="submit">{{ __('settings::screens.save') }}</x-ui.button>
    </form>
@endcomponent
