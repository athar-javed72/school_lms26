@component('layouts.app', ['title' => __('academic::screens.teaching_groups.title')])
    @if ($selectedSession)
        <x-slot:banner>
            <x-academic.session-banner :session="$selectedSession" :force="true" />
        </x-slot:banner>
    @endif

    <x-ui.page-header
        :title="__('academic::screens.teaching_groups.title')"
        :subtitle="__('academic::screens.teaching_groups.subtitle')"
    />

    @if (session('status'))
        <x-ui.alert tone="success" class="mb-4">{{ session('status') }}</x-ui.alert>
    @endif

    @if ($errors->any())
        <x-ui.alert tone="danger" class="mb-4">{{ $errors->first() }}</x-ui.alert>
    @endif

    @if ($groups->isEmpty())
        <x-ui.empty-state :title="__('academic::screens.teaching_groups.empty_title')" :body="__('academic::screens.teaching_groups.empty_body')" />
    @else
        <x-ui.table :caption="__('academic::screens.teaching_groups.title')">
            <x-slot:head>
                <tr>
                    <th scope="col" class="min-w-40 px-4 py-3 text-start">{{ __('academic::screens.teaching_groups.name') }}</th>
                    @if ($showBranchColumn)
                        <th scope="col" class="min-w-36 px-4 py-3 text-start">{{ __('academic::screens.common.branch') }}</th>
                    @endif
                    <th scope="col" class="min-w-40 px-4 py-3 text-start">{{ __('academic::screens.classes.name') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.subjects.title') }}</th>
                    <th scope="col" class="px-4 py-3 text-end">{{ __('academic::screens.sections.capacity') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.sections.room') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.common.status') }}</th>
                </tr>
            </x-slot:head>
            @foreach ($groups as $tg)
                <tr>
                    <td class="min-w-40 px-4 py-3 font-medium text-ink">
                        <a href="{{ route('app.academic.teaching_groups.show', $tg) }}" class="text-primary-text underline-offset-2 hover:underline">
                            {{ $tg->name }}
                        </a>
                    </td>
                    @if ($showBranchColumn)
                        <td class="min-w-36 px-4 py-3 text-ink-muted">{{ $tg->branch?->name }}</td>
                    @endif
                    <td class="min-w-40 px-4 py-3 text-ink-muted">{{ $tg->academicClass?->displayName() }}</td>
                    <td class="px-4 py-3 text-ink-muted">{{ $tg->subject?->displayName() }}</td>
                    <td class="px-4 py-3 text-end"><bdi dir="ltr">{{ $tg->capacity ?? '—' }}</bdi></td>
                    <td class="px-4 py-3 text-ink-muted"><bdi dir="ltr">{{ $tg->room?->code ?? '—' }}</bdi></td>
                    <td class="px-4 py-3"><x-ui.status-pill :status="$tg->is_active ? 'active' : 'inactive'" /></td>
                </tr>
            @endforeach
        </x-ui.table>
        <div class="mt-4">{{ $groups->links() }}</div>
    @endif
@endcomponent
