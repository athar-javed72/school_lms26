@component('layouts.app', ['title' => __('organization::screens.departments.title')])
    <x-ui.page-header :title="__('organization::screens.departments.title')" />
    <form method="post" action="{{ route('app.organization.departments.store') }}" class="mb-8 grid max-w-xl gap-4">
        @csrf
        <x-ui.field :label="__('organization::screens.departments.name')" for="name" required>
            <x-ui.input name="name" id="name" required />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.departments.name_ur')" for="name_ur">
            <x-ui.input name="name_ur" id="name_ur" dir="rtl" />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.departments.code')" for="code">
            <x-ui.input name="code" id="code" />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.departments.branch')" for="branch_uuid">
            <select name="branch_uuid" id="branch_uuid" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm">
                <option value="">{{ __('ui.not_set') }}</option>
                @foreach ($branches as $branch)
                    <option value="{{ $branch->uuid }}">{{ $branch->name }}</option>
                @endforeach
            </select>
        </x-ui.field>
        <x-ui.button type="submit">{{ __('organization::screens.save') }}</x-ui.button>
    </form>
    @forelse ($departments as $department)
        <p class="text-sm">{{ $department->name }}</p>
    @empty
        <p class="text-sm text-ink-muted">{{ __('organization::screens.departments.empty') }}</p>
    @endforelse
@endcomponent
