@component('layouts.app', ['title' => __('organization::screens.profile.title')])
    <x-ui.page-header :title="__('organization::screens.profile.title')" />
    <p class="mb-4 text-sm">{{ __('organization::screens.profile.head_office') }}: {{ $headOffice?->name ?? __('organization::screens.profile.head_office_empty') }}</p>
    <form method="post" action="{{ route('app.organization.profile.update') }}" class="grid max-w-xl gap-4">
        @csrf
        @method('PUT')
        <x-ui.field :label="__('organization::screens.profile.legal_name')" for="legal_name" required>
            <x-ui.input name="legal_name" id="legal_name" :value="$organization->legal_name" required />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.profile.display_name')" for="display_name" required>
            <x-ui.input name="display_name" id="display_name" :value="$organization->display_name" required />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.profile.display_name_ur')" for="display_name_ur">
            <x-ui.input name="display_name_ur" id="display_name_ur" dir="rtl" :value="$organization->display_name_ur" />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.profile.ntn')" for="ntn">
            <x-ui.input name="ntn" id="ntn" :value="$organization->ntn" />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.profile.address')" for="address">
            <x-ui.input name="address" id="address" :value="$organization->address" />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.profile.city')" for="city">
            <x-ui.input name="city" id="city" :value="$organization->city" />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.profile.phone')" for="phone">
            <x-ui.input name="phone" id="phone" type="tel" :value="$organization->phone" />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.profile.email')" for="email">
            <x-ui.input name="email" id="email" type="email" :value="$organization->email" />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.profile.timezone')" for="timezone" required>
            <x-ui.input name="timezone" id="timezone" :value="$organization->timezone" required />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.profile.currency')" for="currency" required>
            <x-ui.input name="currency" id="currency" :value="$organization->currency" required maxlength="3" />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.profile.locale')" for="default_locale" required>
            <select name="default_locale" id="default_locale" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm">
                <option value="en" @selected($organization->default_locale === 'en')>{{ __('organization::screens.locale_en') }}</option>
                <option value="ur" @selected($organization->default_locale === 'ur')>{{ __('organization::screens.locale_ur') }}</option>
            </select>
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.profile.fiscal_month')" for="fiscal_year_start_month" required>
            <x-ui.input name="fiscal_year_start_month" id="fiscal_year_start_month" type="number" :value="$organization->fiscal_year_start_month" required />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.profile.reason')" for="reason">
            <x-ui.input name="reason" id="reason" />
        </x-ui.field>
        <x-ui.button type="submit">{{ __('organization::screens.save') }}</x-ui.button>
    </form>
@endcomponent
