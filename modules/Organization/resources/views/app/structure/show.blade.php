@component('layouts.app', ['title' => __('organization::screens.structure.title')])
    <x-ui.page-header :title="__('organization::screens.structure.title')" />
    <h2 class="mb-2 text-base font-semibold">{{ $organization->display_name }}</h2>
    <h3 class="mb-2 text-sm font-semibold">{{ __('organization::screens.structure.institutions') }}</h3>
    @forelse ($institutions as $institution)
        <p class="text-sm">{{ $institution->name }} ({{ $institution->branches_count }})</p>
    @empty
        <p class="text-sm text-ink-muted">{{ __('organization::screens.structure.empty') }}</p>
    @endforelse
    <h3 class="mb-2 mt-4 text-sm font-semibold">{{ __('organization::screens.structure.branches') }}</h3>
    @foreach ($branches as $branch)
        <p class="text-sm">{{ $branch->name }}</p>
    @endforeach
    <h3 class="mb-2 mt-4 text-sm font-semibold">{{ __('organization::screens.structure.departments') }}</h3>
    @foreach ($departments as $department)
        <p class="text-sm">{{ $department->name }}</p>
    @endforeach
@endcomponent
