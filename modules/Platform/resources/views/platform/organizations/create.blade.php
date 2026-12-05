@component('layouts.platform', ['title' => __('platform::screens.organizations.create')])
    <x-ui.page-header :title="__('platform::screens.organizations.create')" />
    <ol class="mb-6 flex flex-wrap gap-2 text-sm">
        @foreach (['organization', 'owner', 'slug', 'plan', 'modules', 'review'] as $name)
            <li class="{{ $step === $name ? 'font-semibold text-ink' : 'text-ink-muted' }}">{{ __('platform::screens.organizations.steps.'.$name) }}</li>
        @endforeach
    </ol>

    @if ($step !== 'review')
        <form method="post" action="{{ route('platform.platform.organizations.draft') }}" class="grid max-w-xl gap-4">
            @csrf
            <input type="hidden" name="step" value="{{ $step }}">
            @if ($step === 'organization')
                <x-ui.field :label="__('platform::screens.organizations.legal_name')" for="legal_name" required>
                    <x-ui.input name="legal_name" id="legal_name" :value="$draft['legal_name'] ?? ''" required />
                </x-ui.field>
                <x-ui.field :label="__('platform::screens.organizations.display_name')" for="display_name" required>
                    <x-ui.input name="display_name" id="display_name" :value="$draft['display_name'] ?? ''" required />
                </x-ui.field>
                <x-ui.field :label="__('platform::screens.organizations.display_name_ur')" for="display_name_ur">
                    <x-ui.input name="display_name_ur" id="display_name_ur" dir="rtl" :value="$draft['display_name_ur'] ?? ''" />
                </x-ui.field>
                <x-ui.field :label="__('platform::screens.organizations.status')" for="status" required>
                    <select name="status" id="status" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm">
                        <option value="trial">{{ \Modules\Organization\Enums\OrganizationStatus::Trial->label() }}</option>
                        <option value="active">{{ \Modules\Organization\Enums\OrganizationStatus::Active->label() }}</option>
                    </select>
                </x-ui.field>
                <x-ui.field :label="__('platform::screens.organizations.timezone')" for="timezone" required>
                    <x-ui.input name="timezone" id="timezone" :value="$draft['timezone'] ?? 'Asia/Karachi'" required />
                </x-ui.field>
                <x-ui.field :label="__('platform::screens.organizations.currency')" for="currency" required>
                    <x-ui.input name="currency" id="currency" :value="$draft['currency'] ?? 'PKR'" required maxlength="3" />
                </x-ui.field>
                <x-ui.field :label="__('platform::screens.organizations.locale')" for="default_locale" required>
                    <select name="default_locale" id="default_locale" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm">
                        <option value="en">{{ __('organization::screens.locale_en') }}</option>
                        <option value="ur">{{ __('organization::screens.locale_ur') }}</option>
                    </select>
                </x-ui.field>
                <x-ui.field :label="__('platform::screens.organizations.fiscal_month')" for="fiscal_year_start_month" required>
                    <x-ui.input name="fiscal_year_start_month" id="fiscal_year_start_month" type="number" :value="$draft['fiscal_year_start_month'] ?? 7" required />
                </x-ui.field>
                <x-ui.field :label="__('platform::screens.organizations.address')" for="address">
                    <x-ui.input name="address" id="address" :value="$draft['address'] ?? ''" />
                </x-ui.field>
                <x-ui.field :label="__('platform::screens.organizations.city')" for="city">
                    <x-ui.input name="city" id="city" :value="$draft['city'] ?? ''" />
                </x-ui.field>
                <x-ui.field :label="__('platform::screens.organizations.phone')" for="phone">
                    <x-ui.input name="phone" id="phone" type="tel" :value="$draft['phone'] ?? ''" />
                </x-ui.field>
                <x-ui.field :label="__('platform::screens.organizations.email')" for="email">
                    <x-ui.input name="email" id="email" type="email" :value="$draft['email'] ?? ''" />
                </x-ui.field>
                <x-ui.field :label="__('platform::screens.organizations.ntn')" for="ntn">
                    <x-ui.input name="ntn" id="ntn" :value="$draft['ntn'] ?? ''" />
                </x-ui.field>
            @elseif ($step === 'owner')
                <x-ui.field :label="__('platform::screens.organizations.owner_name')" for="owner_name" required>
                    <x-ui.input name="owner_name" id="owner_name" :value="$draft['owner_name'] ?? ''" required />
                </x-ui.field>
                <x-ui.field :label="__('platform::screens.organizations.owner_name_ur')" for="owner_name_ur">
                    <x-ui.input name="owner_name_ur" id="owner_name_ur" dir="rtl" :value="$draft['owner_name_ur'] ?? ''" />
                </x-ui.field>
                <x-ui.field :label="__('platform::screens.organizations.owner_email')" for="owner_email">
                    <x-ui.input name="owner_email" id="owner_email" type="email" :value="$draft['owner_email'] ?? ''" />
                </x-ui.field>
                <x-ui.field :label="__('platform::screens.organizations.owner_mobile')" for="owner_mobile">
                    <x-ui.input name="owner_mobile" id="owner_mobile" type="tel" :value="$draft['owner_mobile'] ?? ''" />
                </x-ui.field>
                <x-ui.field :label="__('platform::screens.organizations.owner_locale')" for="owner_locale" required>
                    <select name="owner_locale" id="owner_locale" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm">
                        <option value="en">{{ __('organization::screens.locale_en') }}</option>
                        <option value="ur">{{ __('organization::screens.locale_ur') }}</option>
                    </select>
                </x-ui.field>
            @elseif ($step === 'slug')
                <x-ui.field :label="__('platform::screens.organizations.slug')" for="slug" required>
                    <x-ui.input name="slug" id="slug" :value="$draft['slug'] ?? ''" required />
                </x-ui.field>
                <p id="slug-availability" class="text-sm text-ink-muted" data-slug-check="{{ route('platform.platform.organizations.slug') }}"></p>
            @elseif ($step === 'plan')
                <x-ui.field :label="__('platform::screens.organizations.plan')" for="plan_id" required>
                    <select name="plan_id" id="plan_id" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm" required>
                        @foreach ($plans as $plan)
                            <option value="{{ $plan->id }}" @selected((int) ($draft['plan_id'] ?? 0) === (int) $plan->id)>{{ $plan->name }}</option>
                        @endforeach
                    </select>
                </x-ui.field>
            @elseif ($step === 'modules')
                <fieldset class="grid gap-2">
                    <legend class="text-sm font-medium">{{ __('platform::screens.organizations.modules') }}</legend>
                    @foreach ($modules as $module)
                        <label class="flex items-center gap-2 text-sm" for="module_{{ $module }}">
                            <input type="checkbox" name="modules[]" id="module_{{ $module }}" value="{{ $module }}">
                            <span>{{ __('platform::modules.'.$module) }}</span>
                        </label>
                    @endforeach
                </fieldset>
            @endif
            <x-ui.button type="submit">{{ __('platform::screens.organizations.continue') }}</x-ui.button>
        </form>
    @else
        <dl class="mb-6 grid gap-2 text-sm">
            <div><dt class="text-ink-muted">{{ __('platform::screens.organizations.display_name') }}</dt><dd>{{ $draft['display_name'] ?? '' }}</dd></div>
            <div><dt class="text-ink-muted">{{ __('platform::screens.organizations.owner_name') }}</dt><dd>{{ $draft['owner_name'] ?? '' }}</dd></div>
            <div><dt class="text-ink-muted">{{ __('platform::screens.organizations.slug') }}</dt><dd>{{ $draft['slug'] ?? '' }}</dd></div>
        </dl>
        <form method="post" action="{{ route('platform.platform.organizations.store') }}">
            @csrf
            <x-ui.button type="submit">{{ __('platform::screens.organizations.create') }}</x-ui.button>
        </form>
    @endif
@endcomponent
