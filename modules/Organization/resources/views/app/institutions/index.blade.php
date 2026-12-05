@component('layouts.app', ['title' => __('organization::screens.institutions.title')])
    <x-ui.page-header :title="__('organization::screens.institutions.title')" />
    <form method="post" action="{{ route('app.organization.institutions.store') }}" class="mb-8 grid max-w-xl gap-4">
        @csrf
        <x-ui.field :label="__('organization::screens.institutions.name')" for="name" required>
            <x-ui.input name="name" id="name" required />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.institutions.name_ur')" for="name_ur">
            <x-ui.input name="name_ur" id="name_ur" dir="rtl" />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.institutions.type')" for="type" required>
            <select name="type" id="type" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm">
                @foreach (\Modules\Organization\Enums\InstitutionType::cases() as $type)
                    <option value="{{ $type->value }}">{{ $type->label() }}</option>
                @endforeach
            </select>
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.institutions.curriculum')" for="curriculum" required>
            <select name="curriculum" id="curriculum" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm">
                @foreach (\Modules\Organization\Enums\InstitutionCurriculum::cases() as $curriculum)
                    <option value="{{ $curriculum->value }}">{{ $curriculum->label() }}</option>
                @endforeach
            </select>
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.institutions.registration_no')" for="registration_no">
            <x-ui.input name="registration_no" id="registration_no" />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.institutions.address')" for="address">
            <x-ui.input name="address" id="address" />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.institutions.phone')" for="phone">
            <x-ui.input name="phone" id="phone" type="tel" />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.institutions.email')" for="email">
            <x-ui.input name="email" id="email" type="email" />
        </x-ui.field>
        <x-ui.button type="submit">{{ __('organization::screens.save') }}</x-ui.button>
    </form>
    @forelse ($institutions as $institution)
        <p class="text-sm">{{ $institution->name }} — {{ $institution->type->label() }} — {{ $institution->curriculum->label() }}</p>
    @empty
        <p class="text-sm text-ink-muted">{{ __('organization::screens.institutions.empty') }}</p>
    @endforelse
@endcomponent
