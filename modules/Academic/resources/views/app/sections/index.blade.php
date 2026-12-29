@component('layouts.app', ['title' => __('academic::screens.sections.title')])
    @if ($selectedSession)
        <x-slot:banner>
            <x-academic.session-banner :session="$selectedSession" :force="true" />
        </x-slot:banner>
    @endif

    <x-ui.page-header
        :title="__('academic::screens.sections.title')"
        :subtitle="__('academic::screens.sections.subtitle')"
    />

    @if (session('status'))
        <x-ui.alert tone="success" class="mb-4">{{ session('status') }}</x-ui.alert>
    @endif

    @if ($errors->any())
        <x-ui.alert tone="danger" class="mb-4">{{ $errors->first() }}</x-ui.alert>
    @endif

    @if ($sections->isEmpty())
        <x-ui.empty-state :title="__('academic::screens.sections.empty_title')" :body="__('academic::screens.sections.empty_body')" />
    @else
        <x-ui.table :caption="__('academic::screens.sections.title')">
            <x-slot:head>
                <tr>
                    <th scope="col" class="min-w-40 px-4 py-3 text-start">{{ __('academic::screens.classes.name') }}</th>
                    @if ($showBranchColumn)
                        <th scope="col" class="min-w-36 px-4 py-3 text-start">{{ __('academic::screens.common.branch') }}</th>
                    @endif
                    <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.sections.name') }}</th>
                    <th scope="col" class="px-4 py-3 text-end">{{ __('academic::screens.sections.capacity') }}</th>
                    <th scope="col" class="px-4 py-3 text-end">{{ __('academic::screens.classes.strength') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.sections.shift') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.sections.wing') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.sections.room') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.common.status') }}</th>
                </tr>
            </x-slot:head>
            @foreach ($sections as $section)
                <tr>
                    <td class="min-w-40 px-4 py-3 font-medium text-ink">
                        @if ($section->academicClass)
                            <a href="{{ route('app.academic.classes.show', $section->academicClass) }}" class="text-primary-text underline-offset-2 hover:underline">
                                {{ $section->academicClass->displayName() }}
                            </a>
                        @endif
                    </td>
                    @if ($showBranchColumn)
                        <td class="min-w-36 px-4 py-3 text-ink-muted">{{ $section->branch?->name }}</td>
                    @endif
                    <td class="px-4 py-3 font-medium text-ink">{{ $section->name }}</td>
                    <td class="px-4 py-3 text-end"><bdi dir="ltr">{{ $section->capacity }}</bdi></td>
                    <td class="px-4 py-3 text-end"><bdi dir="ltr">{{ $strengths[$section->id] ?? 0 }}</bdi></td>
                    <td class="px-4 py-3 text-ink-muted">{{ $section->shift?->name ?? '—' }}</td>
                    <td class="px-4 py-3 text-ink-muted">{{ $section->wing?->label() ?? '—' }}</td>
                    <td class="px-4 py-3 text-ink-muted"><bdi dir="ltr">{{ $section->room?->code ?? '—' }}</bdi></td>
                    <td class="px-4 py-3"><x-ui.status-pill :status="$section->is_active ? 'active' : 'inactive'" /></td>
                </tr>
            @endforeach
        </x-ui.table>
        <div class="mt-4">{{ $sections->links() }}</div>
    @endif
@endcomponent
