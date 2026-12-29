@component('layouts.app', ['title' => __('academic::screens.classes.title')])
    @if ($selectedSession)
        <x-slot:banner>
            <x-academic.session-banner :session="$selectedSession" :force="true" />
        </x-slot:banner>
    @endif

    <x-ui.page-header
        :title="__('academic::screens.classes.title')"
        :subtitle="__('academic::screens.classes.subtitle')"
    />

    @if (session('status'))
        <x-ui.alert tone="success" class="mb-4">{{ session('status') }}</x-ui.alert>
    @endif

    @if ($errors->any())
        <x-ui.alert tone="danger" class="mb-4">{{ $errors->first() }}</x-ui.alert>
    @endif

    <x-ui.card class="mb-4">
        <form method="get" action="{{ route('app.academic.classes.index') }}" class="flex flex-wrap items-end gap-3">
            <x-ui.field :label="__('academic::screens.sessions.name')" for="filter_class_session">
                <select id="filter_class_session" name="session" class="min-h-11 rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                    @foreach ($sessions as $s)
                        <option value="{{ $s->uuid }}" @selected($selectedSession?->uuid === $s->uuid)>
                            {{ $s->name }} ({{ $s->status->label() }})
                        </option>
                    @endforeach
                </select>
            </x-ui.field>
            <x-ui.button type="submit" variant="secondary" icon="filter">
                {{ __('academic::screens.common.apply_filters') }}
            </x-ui.button>
        </form>
    </x-ui.card>

    @if ($classes->isEmpty())
        <x-ui.empty-state
            :title="__('academic::screens.classes.empty_title')"
            :body="__('academic::screens.classes.empty_body')"
        />
    @else
        <x-ui.table :caption="__('academic::screens.classes.title')" class="mb-6">
            <x-slot:head>
                <tr>
                    <th scope="col" class="min-w-44 px-4 py-3 text-start">{{ __('academic::screens.classes.name') }}</th>
                    @if ($showBranchColumn)
                        <th scope="col" class="min-w-36 px-4 py-3 text-start">{{ __('academic::screens.common.branch') }}</th>
                    @endif
                    <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.levels.single') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.classes.study_group') }}</th>
                    <th scope="col" class="px-4 py-3 text-end">{{ __('academic::screens.classes.sections_count') }}</th>
                    <th scope="col" class="px-4 py-3 text-end">{{ __('academic::screens.classes.strength') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.common.status') }}</th>
                    <th scope="col" class="px-4 py-3 text-end">{{ __('ui.actions') }}</th>
                </tr>
            </x-slot:head>
            @foreach ($classes as $class)
                <tr>
                    <td class="min-w-44 px-4 py-3 font-medium text-ink">
                        <a href="{{ route('app.academic.classes.show', $class) }}" class="text-primary-text underline-offset-2 hover:underline">
                            {{ $class->displayName() }}
                        </a>
                    </td>
                    @if ($showBranchColumn)
                        <td class="min-w-36 px-4 py-3 text-ink-muted">{{ $class->branch?->name }}</td>
                    @endif
                    <td class="px-4 py-3 text-ink-muted">{{ $class->educationLevel?->displayName() }}</td>
                    <td class="px-4 py-3 text-ink-muted">{{ $class->studyGroup?->displayName() }}</td>
                    <td class="px-4 py-3 text-end"><bdi dir="ltr">{{ $class->active_sections_count }}</bdi></td>
                    <td class="px-4 py-3 text-end"><bdi dir="ltr">{{ $strengthByClass[$class->id] ?? 0 }}</bdi></td>
                    <td class="px-4 py-3">
                        <x-ui.status-pill :status="$class->is_active ? 'active' : 'inactive'" />
                    </td>
                    <td class="px-4 py-3 text-end">
                        <x-ui.button :href="route('app.academic.classes.show', $class)" variant="secondary" size="sm">
                            {{ __('academic::screens.common.open') }}
                        </x-ui.button>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        <div class="mb-6">{{ $classes->links() }}</div>
    @endif

    @if ($canCreateInSession && $selectedSession && $levels->isNotEmpty() && $groups->isNotEmpty())
        <x-ui.card class="max-w-3xl">
            <h2 class="mb-4 text-base font-semibold text-ink">{{ __('academic::screens.classes.add_heading') }}</h2>
            <form method="post" action="{{ route('app.academic.classes.store') }}" class="grid gap-4 md:grid-cols-2">
                @csrf
                <input type="hidden" name="academic_session_uuid" value="{{ $selectedSession->uuid }}">
                <x-ui.field :label="__('academic::screens.levels.single')" for="new_class_level" :required="true">
                    <select id="new_class_level" name="education_level_uuid" required class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                        @foreach ($levels as $lvl)
                            <option value="{{ $lvl->uuid }}" @selected(old('education_level_uuid') === $lvl->uuid)>
                                {{ $lvl->displayName() }}
                            </option>
                        @endforeach
                    </select>
                </x-ui.field>
                <x-ui.field :label="__('academic::screens.classes.study_group')" for="new_class_group" :required="true">
                    <select id="new_class_group" name="study_group_uuid" required class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                        @foreach ($groups as $grp)
                            <option value="{{ $grp->uuid }}" @selected(old('study_group_uuid') === $grp->uuid)>
                                {{ $grp->displayName() }}
                            </option>
                        @endforeach
                    </select>
                </x-ui.field>
                <x-ui.field :label="__('academic::screens.classes.custom_name_en')" for="new_class_name">
                    <x-ui.input id="new_class_name" name="name" :value="old('name')" maxlength="100" />
                </x-ui.field>
                <x-ui.field :label="__('academic::screens.classes.custom_name_ur')" for="new_class_name_ur">
                    <x-ui.input id="new_class_name_ur" name="name_ur" :value="old('name_ur')" maxlength="100" dir="rtl" />
                </x-ui.field>
                <div class="md:col-span-2 flex justify-end">
                    <x-ui.button type="submit" variant="primary" icon="plus">
                        {{ __('academic::screens.classes.add_action') }}
                    </x-ui.button>
                </div>
            </form>
        </x-ui.card>
    @elseif (! $isAllBranches && $creationBlockedReason && auth()->user()?->can('create', \Modules\Academic\Models\AcademicClass::class))
        <x-ui.alert tone="info">{{ $creationBlockedReason }}</x-ui.alert>
    @endif
@endcomponent
