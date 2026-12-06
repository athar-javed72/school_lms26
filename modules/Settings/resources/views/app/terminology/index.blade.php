@component('layouts.app', ['title' => __('settings::screens.terminology.title')])
    <x-ui.page-header :title="__('settings::screens.terminology.title')" :subtitle="__('settings::screens.terminology.intro')" />
    <p class="mb-4 text-sm text-ink">{{ __('terms.class') }}</p>

    <form method="post" action="{{ route('app.settings.terminology.update') }}" class="mb-8 grid max-w-xl gap-4" x-data="settingsTermPreview" data-value="{{ old('value', '') }}">
        @csrf
        @method('PUT')
        <x-ui.field :label="__('settings::screens.terminology.key')" for="translation_key" required>
            <select id="translation_key" name="translation_key" class="h-11 w-full rounded-md border border-border-strong bg-surface px-3 text-sm">
                @foreach ($rows as $row)
                    <option value="{{ $row['key'] }}" @selected(old('translation_key') === $row['key'])>{{ $row['english'] }}</option>
                @endforeach
            </select>
        </x-ui.field>
        <x-ui.field :label="__('settings::screens.terminology.locale')" for="locale" required>
            <select id="locale" name="locale" class="h-11 w-full rounded-md border border-border-strong bg-surface px-3 text-sm">
                <option value="en" @selected(old('locale', 'en') === 'en')>{{ __('settings::screens.options.en') }}</option>
                <option value="ur" @selected(old('locale') === 'ur')>{{ __('settings::screens.options.ur') }}</option>
            </select>
        </x-ui.field>
        <x-ui.field :label="__('settings::screens.terminology.value')" for="value" required>
            <x-ui.input id="value" name="value" x-model="value" :value="old('value')" required />
        </x-ui.field>
        <p class="text-sm text-ink-muted">{{ __('settings::screens.terminology.preview') }}: <span class="text-ink" x-text="value"></span></p>
        <p class="text-sm text-ink-subtle">{{ __('settings::screens.terminology.example') }}</p>
        <div class="flex flex-wrap gap-3">
            <x-ui.button type="submit" name="preview" value="1" variant="secondary">{{ __('settings::screens.terminology.preview_button') }}</x-ui.button>
            <x-ui.button type="submit">{{ __('settings::screens.terminology.save') }}</x-ui.button>
        </div>
    </form>

    <x-ui.table>
        <x-slot:head>
            <tr>
                <th class="px-3 py-2 text-start">{{ __('settings::screens.terminology.key') }}</th>
                <th class="px-3 py-2 text-start">{{ __('settings::screens.options.en') }}</th>
                <th class="px-3 py-2 text-start">{{ __('settings::screens.options.ur') }}</th>
            </tr>
        </x-slot:head>
        @foreach ($rows as $row)
            <tr>
                <td class="px-3 py-2"><bdi dir="ltr">{{ $row['key'] }}</bdi></td>
                <td class="px-3 py-2">{{ $row['override_en'] ?? $row['english'] }}</td>
                <td class="px-3 py-2" dir="rtl">{{ $row['override_ur'] ?? $row['urdu'] }}</td>
            </tr>
        @endforeach
    </x-ui.table>
@endcomponent
