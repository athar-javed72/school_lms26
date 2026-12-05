@component('layouts.app', ['title' => __('organization::screens.branches.title')])
    <x-ui.page-header :title="__('organization::screens.branches.title')" />
    <form method="post" action="{{ route('app.organization.branches.store') }}" class="mb-8 grid max-w-xl gap-4">
        @csrf
        <x-ui.field :label="__('organization::screens.branches.institution')" for="institution_uuid" required>
            <select name="institution_uuid" id="institution_uuid" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm" required>
                @foreach ($institutions as $institution)
                    <option value="{{ $institution->uuid }}">{{ $institution->name }}</option>
                @endforeach
            </select>
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.branches.code')" for="code" required>
            <x-ui.input name="code" id="code" required />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.branches.name')" for="name" required>
            <x-ui.input name="name" id="name" required />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.branches.name_ur')" for="name_ur">
            <x-ui.input name="name_ur" id="name_ur" dir="rtl" />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.branches.city')" for="city">
            <x-ui.input name="city" id="city" />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.branches.address')" for="address">
            <x-ui.input name="address" id="address" />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.branches.phone')" for="phone">
            <x-ui.input name="phone" id="phone" type="tel" />
        </x-ui.field>
        <x-ui.button type="submit">{{ __('organization::screens.save') }}</x-ui.button>
    </form>
    @forelse ($branches as $branch)
        <p class="text-sm">
            <a class="text-primary-text" href="{{ route('app.organization.branches.edit', $branch) }}">{{ $branch->name }}</a>
            — {{ $branch->city }} — {{ $branch->status->label() }} — {{ __('organization::screens.branches.students_pending') }}
        </p>
    @empty
        <p class="text-sm text-ink-muted">{{ __('organization::screens.branches.empty') }}</p>
    @endforelse
@endcomponent
