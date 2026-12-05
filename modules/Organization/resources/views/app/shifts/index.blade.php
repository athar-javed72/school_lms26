@component('layouts.app', ['title' => __('organization::screens.shifts.title')])
    <x-ui.page-header :title="__('organization::screens.shifts.title')" />
    <form method="post" action="{{ route('app.organization.shifts.store') }}" class="mb-8 grid max-w-xl gap-4">
        @csrf
        <x-ui.field :label="__('organization::screens.shifts.branch')" for="branch_uuid" required>
            <select name="branch_uuid" id="branch_uuid" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm" required>
                @foreach ($branches as $branch)
                    <option value="{{ $branch->uuid }}">{{ $branch->name }}</option>
                @endforeach
            </select>
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.shifts.name')" for="name" required>
            <x-ui.input name="name" id="name" required />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.shifts.name_ur')" for="name_ur">
            <x-ui.input name="name_ur" id="name_ur" dir="rtl" />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.shifts.starts_at')" for="starts_at" required>
            <x-ui.input name="starts_at" id="starts_at" type="time" required />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.shifts.ends_at')" for="ends_at" required>
            <x-ui.input name="ends_at" id="ends_at" type="time" required />
        </x-ui.field>
        <fieldset class="grid gap-2">
            <legend class="text-sm font-medium">{{ __('organization::screens.shifts.working_days') }}</legend>
            @foreach (['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'] as $day)
                <label class="flex items-center gap-2 text-sm" for="day_{{ $day }}">
                    <input type="checkbox" name="working_days[]" id="day_{{ $day }}" value="{{ $day }}">
                    <span>{{ __('organization::screens.shifts.days.'.$day) }}</span>
                </label>
            @endforeach
        </fieldset>
        <label class="flex items-center gap-2 text-sm" for="is_default">
            <input type="checkbox" name="is_default" id="is_default" value="1">
            <span>{{ __('organization::screens.shifts.default') }}</span>
        </label>
        <x-ui.button type="submit">{{ __('organization::screens.save') }}</x-ui.button>
    </form>
    @forelse ($shifts as $shift)
        <p class="text-sm">{{ $shift->name }}</p>
    @empty
        <p class="text-sm text-ink-muted">{{ __('organization::screens.shifts.empty') }}</p>
    @endforelse
@endcomponent
