@component('layouts.app', ['title' => __('organization::screens.onboarding.title')])
    <x-ui.page-header :title="__('organization::screens.onboarding.title')" />
    <p class="mb-4 text-sm text-ink-muted">{{ __('organization::screens.onboarding.intro') }}</p>
    <ol class="mb-8 space-y-2 text-sm">
        @foreach ($steps as $step)
            <li class="flex flex-wrap items-center gap-2">
                @if (! empty($step['route']) && \Illuminate\Support\Facades\Route::has($step['route']))
                    <a href="{{ route($step['route']) }}" class="font-medium text-primary-text underline-offset-2 hover:underline">
                        {{ __($step['label_key']) }}
                    </a>
                @else
                    <span>{{ __($step['label_key']) }}</span>
                @endif
                <x-ui.status-pill :status="$step['completed'] ? 'completed' : 'pending'" />
            </li>
        @endforeach
    </ol>

    <form method="post" action="{{ route('app.organization.onboarding.profile') }}" class="mb-8 grid max-w-xl gap-4">
        @csrf
        <h2 class="text-base font-semibold">{{ __('organization::screens.onboarding.steps.profile') }}</h2>
        <x-ui.field :label="__('organization::screens.profile.legal_name')" for="legal_name" required>
            <x-ui.input name="legal_name" id="legal_name" :value="$organization->legal_name" required />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.profile.display_name')" for="display_name" required>
            <x-ui.input name="display_name" id="display_name" :value="$organization->display_name" required />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.profile.display_name_ur')" for="display_name_ur">
            <x-ui.input name="display_name_ur" id="display_name_ur" dir="rtl" :value="$organization->display_name_ur" />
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
        <x-ui.button type="submit">{{ __('organization::screens.save') }}</x-ui.button>
    </form>

    <form method="post" action="{{ route('app.organization.onboarding.single_school') }}" class="mb-8 grid max-w-xl gap-4">
        @csrf
        <h2 class="text-base font-semibold">{{ __('organization::screens.onboarding.single_school') }}</h2>
        <p class="text-sm text-ink-muted">{{ __('organization::screens.onboarding.single_school_help') }}</p>
        <x-ui.field :label="__('organization::screens.onboarding.name')" for="school_name" required>
            <x-ui.input name="name" id="school_name" :value="$organization->display_name" required />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.onboarding.type')" for="type" required>
            <select name="type" id="type" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm">
                @foreach (\Modules\Organization\Enums\InstitutionType::cases() as $type)
                    <option value="{{ $type->value }}">{{ $type->label() }}</option>
                @endforeach
            </select>
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.onboarding.curriculum')" for="curriculum" required>
            <select name="curriculum" id="curriculum" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm">
                @foreach (\Modules\Organization\Enums\InstitutionCurriculum::cases() as $curriculum)
                    <option value="{{ $curriculum->value }}">{{ $curriculum->label() }}</option>
                @endforeach
            </select>
        </x-ui.field>
        <x-ui.button type="submit">{{ __('organization::screens.onboarding.single_school') }}</x-ui.button>
    </form>

    @if ($branches->isNotEmpty())
        <form method="post" action="{{ route('app.organization.onboarding.shift') }}" class="grid max-w-xl gap-4">
            @csrf
            <h2 class="text-base font-semibold">{{ __('organization::screens.onboarding.steps.shifts') }}</h2>
            <x-ui.field :label="__('organization::screens.shifts.branch')" for="branch_uuid" required>
                <select name="branch_uuid" id="branch_uuid" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm">
                    @foreach ($branches as $branch)
                        <option value="{{ $branch->uuid }}">{{ $branch->name }}</option>
                    @endforeach
                </select>
            </x-ui.field>
            <x-ui.field :label="__('organization::screens.shifts.name')" for="shift_name" required>
                <x-ui.input name="name" id="shift_name" required />
            </x-ui.field>
            <x-ui.field :label="__('organization::screens.shifts.starts_at')" for="starts_at" required>
                <x-ui.input name="starts_at" id="starts_at" type="time" value="08:00" required />
            </x-ui.field>
            <x-ui.field :label="__('organization::screens.shifts.ends_at')" for="ends_at" required>
                <x-ui.input name="ends_at" id="ends_at" type="time" value="14:00" required />
            </x-ui.field>
            <fieldset class="grid gap-2">
                <legend class="text-sm font-medium">{{ __('organization::screens.shifts.working_days') }}</legend>
                @foreach (['mon', 'tue', 'wed', 'thu', 'fri', 'sat'] as $day)
                    <label class="flex items-center gap-2 text-sm" for="day_{{ $day }}">
                        <input type="checkbox" name="working_days[]" id="day_{{ $day }}" value="{{ $day }}" @checked($day !== 'sat')>
                        <span>{{ __('organization::screens.shifts.days.'.$day) }}</span>
                    </label>
                @endforeach
            </fieldset>
            <x-ui.button type="submit">{{ __('organization::screens.save') }}</x-ui.button>
        </form>
    @endif
@endcomponent
